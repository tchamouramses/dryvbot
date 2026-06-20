<?php

namespace App\Imports;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Room;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithValidation;

class OrderImport implements ToModel, WithHeadingRow, WithValidation
{
    public function __construct(private readonly int $userId) {}

    public function model(array $row): ?Order
    {
        $defaultDepartureRoom = Room::where('code', 'salle_pharmacie')->first();
        $departureRoom = null;

        if (! empty($row['salle_depart'])) {
            $departureRoom = Room::where('code', $row['salle_depart'])->first();
        }

        if ($departureRoom === null) {
            $departureRoom = $defaultDepartureRoom;
        }

        $arrivalRoom = Room::where('code', $row['salle_arrivee'] ?? '')->first();

        if ($arrivalRoom === null) {
            return null;
        }

        return new Order([
            'created_by' => $this->userId,
            'departure_room_id' => $departureRoom?->id,
            'arrival_room_id' => $arrivalRoom->id,
            'expected_delivery_at' => $row['date_livraison'],
            'content' => $row['contenu'] ?? null,
            'notes' => $row['notes'] ?? null,
            'status' => OrderStatus::Pending,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'salle_depart' => ['nullable', 'string'],
            'salle_arrivee' => ['required', 'string'],
            'date_livraison' => ['required'],
        ];
    }
}
