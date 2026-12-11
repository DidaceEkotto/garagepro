<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Ordre de réparation (OR) avec suivi de diagnostic, tâches et totaux en FCFA.
 */
class RepairOrder extends Model
{
    use BelongsToTenant, HasFactory;

    public const TYPE_ATELIER = 'atelier';
    public const TYPE_COMPTOIR = 'comptoir';

    public const STATUS_PENDING = 'en_attente';
    public const STATUS_DIAGNOSTIC = 'diagnostic';
    public const STATUS_QUOTE_SENT = 'devis_envoye';
    public const STATUS_IN_PROGRESS = 'en_cours';
    public const STATUS_PAUSED = 'en_pause';
    public const STATUS_WAITING_PARTS = 'attente_piece';
    public const STATUS_QUALITY_CHECK = 'controle_qualite';
    public const STATUS_COMPLETED = 'termine';
    public const STATUS_CLOSED = 'cloture';
    public const STATUS_DELIVERED = 'livre';

    protected $fillable = [
        'tenant_id',
        'agency_id',
        'customer_id',
        'owner_customer_id',
        'owner_name',
        'vehicle_id',
        'reception_id',
        'assigned_mechanic_id',
        'bay_name',
        'mechanic_notified_at',
        'mechanic_acknowledged_at',
        'order_number',
        'order_type',
        'tracking_token',
        'status',
        'closed_at',
        'closed_by',
        'priority',
        'customer_complaint',
        'work_description',
        'labor_lines',
        'tst_lines',
        'ast_lines',
        'petite_fourniture_amount',
        'diagnostic_started_at',
        'diagnostic_ended_at',
        'diagnostic_checklist',
        'fault_codes',
        'diagnostic_notes',
        'mechanic_note',
        'subtotal_ht',
        'vat_rate',
        'discount_amount',
        'vat_amount',
        'total_ttc',
    ];

    protected static function booted(): void
    {
        static::creating(function (RepairOrder $order) {
            if (empty($order->tracking_token)) {
                $order->tracking_token = Str::random(24);
            }
        });
    }

    public function ensureTrackingToken(): string
    {
        if (empty($this->tracking_token)) {
            $this->update(['tracking_token' => Str::random(24)]);
        }

        return $this->tracking_token;
    }

    protected function casts(): array
    {
        return [
            'closed_at' => 'datetime',
            'diagnostic_started_at' => 'datetime',
            'diagnostic_ended_at' => 'datetime',
            'diagnostic_checklist' => 'array',
            'fault_codes' => 'array',
            'labor_lines' => 'array',
            'tst_lines' => 'array',
            'ast_lines' => 'array',
            'petite_fourniture_amount' => 'integer',
            'subtotal_ht' => 'integer',
            'vat_rate' => 'decimal:2',
            'discount_amount' => 'integer',
            'vat_amount' => 'integer',
            'total_ttc' => 'integer',
        ];
    }

    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function ownerCustomer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'owner_customer_id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function reception(): BelongsTo
    {
        return $this->belongsTo(VehicleReception::class, 'reception_id');
    }

    public function mechanic(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_mechanic_id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(RepairTask::class);
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }
}
