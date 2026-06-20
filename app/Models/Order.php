<?php

namespace App\Models;

use App\Enums\OrderStatus;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $reference
 * @property int $created_by
 * @property int|null $departure_room_id
 * @property int $arrival_room_id
 * @property Carbon $expected_delivery_at
 * @property OrderStatus $status
 * @property int|null $planned_sequence
 * @property string|null $content
 * @property string|null $notes
 * @property string|null $dt_salle_id_depart
 * @property string|null $dt_salle_id_arrivee
 * @property Carbon|null $dt_date_depart
 * @property Carbon|null $dt_date_arrivee
 * @property int|null $dt_duree_annee
 * @property int|null $dt_duree_mois
 * @property int|null $dt_duree_jour
 * @property int|null $dt_duree_heure
 * @property int|null $dt_duree_minute
 * @property int|null $cancelled_by
 * @property string|null $cancellation_reason
 * @property Carbon|null $cancelled_at
 * @property Carbon|null $delivered_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'reference', 'created_by', 'departure_room_id', 'arrival_room_id',
    'expected_delivery_at', 'status', 'planned_sequence', 'content',
    'notes', 'dt_salle_id_depart', 'dt_salle_id_arrivee',
    'dt_date_depart', 'dt_date_arrivee', 'dt_duree_annee', 'dt_duree_mois',
    'dt_duree_jour', 'dt_duree_heure', 'dt_duree_minute',
    'cancelled_by', 'cancellation_reason', 'cancelled_at', 'delivered_at',
])]
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (Order $order): void {
            if (empty($order->reference)) {
                $order->reference = 'ORD-' . strtoupper(Str::random(8));
            }
        });
    }

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'expected_delivery_at' => 'datetime',
            'dt_date_depart' => 'datetime',
            'dt_date_arrivee' => 'datetime',
            'cancelled_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<Room, $this> */
    public function departureRoom(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'departure_room_id');
    }

    /** @return BelongsTo<Room, $this> */
    public function arrivalRoom(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'arrival_room_id');
    }

    /** @return BelongsTo<User, $this> */
    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    /**
     * @return array{annee: int|null, mois: int|null, jour: int|null, heure: int|null, minute: int|null}
     */
    public function getDtDureeAttribute(): array
    {
        return [
            'annee' => $this->dt_duree_annee,
            'mois' => $this->dt_duree_mois,
            'jour' => $this->dt_duree_jour,
            'heure' => $this->dt_duree_heure,
            'minute' => $this->dt_duree_minute,
        ];
    }

    public function getDtDureeInMinutesAttribute(): int
    {
        return (($this->dt_duree_annee ?? 0) * 525600)
            + (($this->dt_duree_mois ?? 0) * 43800)
            + (($this->dt_duree_jour ?? 0) * 1440)
            + (($this->dt_duree_heure ?? 0) * 60)
            + ($this->dt_duree_minute ?? 0);
    }
}
