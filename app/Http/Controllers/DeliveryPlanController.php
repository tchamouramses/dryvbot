<?php

namespace App\Http\Controllers;

use App\Models\DeliveryPlan;
use App\Models\Room;
use App\Services\DeliveryPlannerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DeliveryPlanController extends Controller
{
    public function __construct(private readonly DeliveryPlannerService $planner) {}

    public function index(): Response
    {
        $activePlan = DeliveryPlan::where('status', 'active')
            ->with('currentRoom')
            ->latest()
            ->first();

        $rooms = Room::where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']);

        return Inertia::render('manager/delivery-plan', [
            'activePlan' => $activePlan,
            'rooms' => $rooms,
        ]);
    }

    public function replan(Request $request): JsonResponse
    {
        $roomId = $request->integer('current_room_id', 0);
        $currentRoom = $roomId ? Room::find($roomId) : null;

        $plan = $this->planner->plan($currentRoom);

        return response()->json(['plan' => $plan]);
    }
}
