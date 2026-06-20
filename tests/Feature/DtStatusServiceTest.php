<?php

use App\Enums\OrderStatus;
use App\Models\DeliveryPlan;
use App\Models\Order;
use App\Models\Room;
use App\Models\User;
use App\Services\DtStatusService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

it('publishes next room command when status is arrived and tasks exist', function () {
    Http::fake(['*' => Http::response(['predicted_minutes' => 5], 200)]);

    $creator = User::factory()->create();
    $departure = Room::factory()->create(['code' => 'salle_pharmacie']);
    $arrivalOne = Room::factory()->create(['code' => 'salle_101']);
    $arrivalTwo = Room::factory()->create(['code' => 'salle_102']);

    $firstOrder = Order::factory()->create([
        'created_by' => $creator->id,
        'departure_room_id' => $departure->id,
        'arrival_room_id' => $arrivalOne->id,
        'status' => OrderStatus::InTransit,
    ]);

    $secondOrder = Order::factory()->create([
        'created_by' => $creator->id,
        'departure_room_id' => $departure->id,
        'arrival_room_id' => $arrivalTwo->id,
        'status' => OrderStatus::Pending,
    ]);

    DeliveryPlan::query()->create([
        'status' => 'active',
        'sequence' => [$firstOrder->id, $secondOrder->id],
        'estimated_times' => [],
    ]);

    $messages = app(DtStatusService::class)->handleStatusEvent([
        'type' => 'status',
        'state' => 'arrived',
        'target' => 'salle_101',
        'robot_position' => ['x' => -8.09, 'y' => -6.60, 'z' => 0.0],
        'position_error_m' => 0.023,
        'duration_s' => 14.2,
    ]);

    expect($messages)->toBe([
        ['type' => 'room_command', 'room' => 'salle_102'],
    ]);

    expect($firstOrder->fresh()->status)->toBe(OrderStatus::Delivered);
});

it('publishes room command when status is idle and planned tasks exist', function () {
    $creator = User::factory()->create();
    $departure = Room::factory()->create(['code' => 'salle_pharmacie']);
    $arrival = Room::factory()->create(['code' => 'salle_201']);

    $order = Order::factory()->create([
        'created_by' => $creator->id,
        'departure_room_id' => $departure->id,
        'arrival_room_id' => $arrival->id,
        'status' => OrderStatus::Pending,
    ]);

    DeliveryPlan::query()->create([
        'status' => 'active',
        'sequence' => [$order->id],
        'estimated_times' => [],
    ]);

    Cache::forget('dt:planned_rooms_queue');

    $messages = app(DtStatusService::class)->handleStatusEvent([
        'type' => 'status',
        'state' => 'idle',
        'target' => 'salle_000',
        'robot_position' => ['x' => 0.0, 'y' => 0.0, 'z' => 0.0],
        'position_error_m' => 0.0,
        'duration_s' => 0.0,
    ]);

    expect($messages)->toBe([
        ['type' => 'room_command', 'room' => 'salle_201'],
    ]);
});

it('does not publish room command when status is idle and no tasks exist', function () {
    Cache::forget('dt:planned_rooms_queue');

    $messages = app(DtStatusService::class)->handleStatusEvent([
        'type' => 'status',
        'state' => 'idle',
        'target' => 'salle_000',
        'robot_position' => ['x' => 0.0, 'y' => 0.0, 'z' => 0.0],
        'position_error_m' => 0.0,
        'duration_s' => 0.0,
    ]);

    expect($messages)->toBe([]);
});
