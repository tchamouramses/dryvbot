<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Events\DeliveryPlanUpdated;
use App\Models\DeliveryPlan;
use App\Models\Order;
use App\Models\Room;
use Illuminate\Support\Collection;

class DeliveryPlannerService
{
    public function __construct(
        private readonly PredictionService $predictionService,
        private readonly DtTaskQueueService $dtTaskQueue,
    ) {}

    /**
     * Re-plan deliveries from the given current room position.
     * Uses a greedy nearest-neighbor algorithm based on predicted delivery times.
     */
    public function plan(Room $currentRoom): DeliveryPlan
    {
        /** @var Collection<int, Order> $pendingOrders */
        $pendingOrders = Order::query()
            ->whereIn('status', [OrderStatus::Pending->value, OrderStatus::InTransit->value])
            ->with(['departureRoom', 'arrivalRoom'])
            ->orderBy('expected_delivery_at')
            ->get();

        $sequence = $this->computeSequence($pendingOrders, $currentRoom);
        $estimatedTimes = $this->computeEstimatedTimes($sequence, $pendingOrders);

        // Deactivate the previous active plan
        DeliveryPlan::query()->where('status', 'active')->update(['status' => 'completed']);

        $plan = DeliveryPlan::create([
            'current_room_id' => $currentRoom->id,
            'status' => 'active',
            'sequence' => $sequence,
            'estimated_times' => $estimatedTimes,
        ]);

        // Update planned_sequence on each order
        foreach ($sequence as $position => $orderId) {
            Order::where('id', $orderId)->update(['planned_sequence' => $position + 1]);
        }

        DeliveryPlanUpdated::dispatch($plan);
        $this->dtTaskQueue->refreshFromActivePlan();

        return $plan;
    }

    /**
     * @param  Collection<int, Order>  $orders
     * @return array<int>
     */
    private function computeSequence(Collection $orders, Room $currentRoom): array
    {
        if ($orders->isEmpty()) {
            return [];
        }

        $remaining = $orders->keyBy('id');
        $sequence = [];
        $currentRoomId = $currentRoom->id;

        while ($remaining->isNotEmpty()) {
            $bestOrderId = null;
            $bestTime = PHP_INT_MAX;

            foreach ($remaining as $order) {
                $predicted = $this->predictionService->predict(
                    (string) $currentRoomId,
                    (string) $order->arrival_room_id,
                    (string) $order->expected_delivery_at
                );

                if ($predicted < $bestTime) {
                    $bestTime = $predicted;
                    $bestOrderId = $order->id;
                }
            }

            if ($bestOrderId === null) {
                break;
            }

            $sequence[] = $bestOrderId;
            $bestOrder = $remaining->get($bestOrderId);
            $currentRoomId = $bestOrder->arrival_room_id;
            $remaining->forget($bestOrderId);
        }

        return $sequence;
    }

    /**
     * @param  array<int>  $sequence
     * @param  Collection<int, Order>  $orders
     * @return array<string, mixed>
     */
    private function computeEstimatedTimes(array $sequence, Collection $orders): array
    {
        $times = [];

        foreach ($sequence as $position => $orderId) {
            $order = $orders->firstWhere('id', $orderId);
            if ($order === null) {
                continue;
            }

            $predictedMinutes = $this->predictionService->predict(
                (string) $order->departure_room_id,
                (string) $order->arrival_room_id,
                (string) $order->expected_delivery_at
            );

            $times[(string) $orderId] = [
                'sequence' => $position + 1,
                'predicted_minutes' => $predictedMinutes,
                'departure_room' => $order->departureRoom?->name,
                'arrival_room' => $order->arrivalRoom?->name,
                'expected_delivery_at' => $order->expected_delivery_at,
            ];
        }

        return $times;
    }
}
