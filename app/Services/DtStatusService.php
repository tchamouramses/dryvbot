<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Events\OrderStatusUpdated;
use App\Models\DeliveryPlan;
use App\Models\Order;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class DtStatusService
{
    public function __construct(
        private readonly DeliveryPlannerService $planner,
        private readonly DtTaskQueueService $taskQueue,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array<int, array{type: string, room: string}>
     */
    public function handleStatusEvent(array $payload, string $process = 'dt:sync-local-socket'): array
    {
        Log::debug('DT payload ignored because type is not status', [
                'type' => $payload,
                'process' => $process,
            ]);
        if (($payload['type'] ?? null) !== 'status') {
            Log::debug('DT payload ignored because type is not status', [
                'type' => $payload['type'] ?? null,
                'process' => $process,
            ]);

            return [];
        }

        $state = Str::lower((string) ($payload['state'] ?? ''));
        if (! in_array($state, ['arrived', 'navigating', 'aborted', 'idle'], true)) {
            Log::debug('DT payload ignored because state is unsupported', [
                'state' => $payload['state'] ?? null,
                'process' => $process,
            ]);

            return [];
        }

        Cache::put('dt:last_status_payload', $payload, now()->addDay());

        $targetRoom = isset($payload['target']) ? trim((string) $payload['target']) : null;
        $currentOrder = $this->resolveCurrentOrder($targetRoom);

        Log::info('DT status accepted', [
            'state' => $state,
            'target_room' => $targetRoom,
            'resolved_order_id' => $currentOrder?->id,
            'process' => $process,
        ]);

        if ($state === 'navigating' && $currentOrder !== null) {
            $this->markOrderInTransit($currentOrder, $process);
        }

        if ($state === 'arrived' && $currentOrder !== null) {
            $this->markOrderDelivered($currentOrder, $process);
            $this->taskQueue->markRoomAsCompleted($targetRoom ?? $currentOrder->arrivalRoom?->code);
        }

        if ($state === 'aborted' && $currentOrder !== null) {
            $this->markOrderPending($currentOrder, $process);
        }

        if (! in_array($state, ['arrived', 'idle'], true)) {
            return [];
        }

        $nextRoom = $this->taskQueue->popNextRoom();

        if ($nextRoom === null) {
            Log::info('No next room command available after status update', [
                'state' => $state,
                'process' => $process,
            ]);

            return [];
        }

        Log::info('Next room command prepared from status update', [
            'room' => $nextRoom,
            'state' => $state,
            'process' => $process,
        ]);

        return [[
            'type' => 'room_command',
            'room' => $nextRoom,
        ]];
    }

    private function markOrderInTransit(Order $order, string $process): void
    {
        if ($order->status !== OrderStatus::Pending) {
            Log::debug('Order not moved to in_transit due to current status', [
                'order_id' => $order->id,
                'current_status' => $order->status->value,
                'process' => $process,
            ]);

            return;
        }

        $order->update(['status' => OrderStatus::InTransit]);
        OrderStatusUpdated::dispatch($order->fresh());
        Log::info('Order marked in transit from DT status', [
            'order_id' => $order->id,
            'process' => $process,
        ]);
    }

    private function markOrderDelivered(Order $order, string $process): void
    {
        if (in_array($order->status, [OrderStatus::Delivered, OrderStatus::Cancelled], true)) {
            Log::debug('Order delivery status update skipped', [
                'order_id' => $order->id,
                'current_status' => $order->status->value,
                'process' => $process,
            ]);

            return;
        }

        $order->update([
            'status' => OrderStatus::Delivered,
            'delivered_at' => now(),
        ]);

        $freshOrder = $order->fresh(['arrivalRoom']);

        if ($freshOrder !== null) {
            OrderStatusUpdated::dispatch($freshOrder);
            $this->planner->plan($freshOrder->arrivalRoom);
            Log::info('Order marked delivered from DT status', [
                'order_id' => $freshOrder->id,
                'arrival_room' => $freshOrder->arrivalRoom?->code,
                'process' => $process,
            ]);
        }
    }

    private function markOrderPending(Order $order, string $process): void
    {
        if ($order->status !== OrderStatus::InTransit) {
            Log::debug('Order not moved back to pending due to current status', [
                'order_id' => $order->id,
                'current_status' => $order->status->value,
                'process' => $process,
            ]);

            return;
        }

        $order->update(['status' => OrderStatus::Pending]);
        OrderStatusUpdated::dispatch($order->fresh());
        Log::warning('Order reverted to pending after DT aborted status', [
            'order_id' => $order->id,
            'process' => $process,
        ]);
    }

    private function resolveCurrentOrder(?string $targetRoom): ?Order
    {
        $activePlan = DeliveryPlan::query()
            ->where('status', 'active')
            ->latest('id')
            ->first();

        if ($activePlan === null || $activePlan->sequence === []) {
            return Order::query()
                ->whereIn('status', [OrderStatus::InTransit->value, OrderStatus::Pending->value])
                ->with('arrivalRoom:id,code')
                ->orderByRaw("CASE WHEN status = 'in_transit' THEN 0 ELSE 1 END")
                ->orderBy('planned_sequence')
                ->orderBy('id')
                ->first();
        }

        $sequence = collect($activePlan->sequence)
            ->map(static fn (mixed $id): int => (int) $id)
            ->values();

        $ordersById = Order::query()
            ->whereIn('id', $sequence)
            ->whereIn('status', [OrderStatus::Pending->value, OrderStatus::InTransit->value])
            ->with('arrivalRoom:id,code')
            ->get()
            ->keyBy('id');

        $sortedOrders = $sequence
            ->map(static fn (int $orderId): ?Order => $ordersById->get($orderId))
            ->filter()
            ->values();

        if ($sortedOrders->isEmpty()) {
            return null;
        }

        if ($targetRoom !== null && trim($targetRoom) !== '') {
            $normalizedTarget = $this->normalizeRoomCode($targetRoom);

            /** @var Order|null $matchingOrder */
            $matchingOrder = $sortedOrders->first(function (Order $order) use ($normalizedTarget): bool {
                $arrivalCode = $order->arrivalRoom?->code;

                return $arrivalCode !== null && $this->normalizeRoomCode($arrivalCode) === $normalizedTarget;
            });

            if ($matchingOrder !== null) {
                return $matchingOrder;
            }
        }

        /** @var Order|null $inTransitOrder */
        $inTransitOrder = $sortedOrders->first(
            static fn (Order $order): bool => $order->status === OrderStatus::InTransit
        );

        return $inTransitOrder ?? $sortedOrders->first();
    }

    private function normalizeRoomCode(string $roomCode): string
    {
        return (string) Str::of($roomCode)
            ->trim()
            ->lower()
            ->replace([' ', '-'], '_');
    }
}
