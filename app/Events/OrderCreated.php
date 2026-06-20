<?php

namespace App\Events;

use App\Models\Order;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class OrderCreated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public readonly Order $order) {}

    /** @return array<int, Channel> */
    public function broadcastOn(): array
    {
        return [
            new Channel('orders'),
        ];
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        \Log::info("message", [$this->order]);
        return [
            'order' => [
                'id' => $this->order->id,
                'reference' => $this->order->reference,
                'status' => $this->order->status->value,
                'status_label' => $this->order->status->label(),
                'departure_room' => $this->order->departureRoom?->name,
                'arrival_room' => $this->order->arrivalRoom?->name,
                'expected_delivery_at' => $this->order->expected_delivery_at?->toIso8601String(),
                'created_at' => $this->order->created_at?->toIso8601String(),
            ],
        ];
    }
}
