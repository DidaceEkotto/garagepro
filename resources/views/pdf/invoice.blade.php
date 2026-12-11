<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>{{ strtoupper($invoice->type) }} {{ $invoice->invoice_number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1e293b; margin: 20px; }
        .top-header { width: 100%; border-bottom: 2px solid #0f172a; padding-bottom: 10px; margin-bottom: 12px; }
        .top-header td { border: none; padding: 0; vertical-align: top; }
        .company-name { font-size: 16px; font-weight: bold; color: #0f172a; text-transform: uppercase; }
        .company-sub { font-size: 10px; color: #475569; margin-top: 2px; }
        .doc-title { text-align: right; font-size: 14px; font-weight: bold; color: #1d4ed8; }
        .doc-date { text-align: right; font-size: 10.5px; color: #334155; margin-top: 4px; }
        .meta-table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .meta-table td { border: 1px solid #cbd5e1; padding: 5px 8px; vertical-align: top; width: 50%; font-size: 10.5px; }
        .meta-row { margin: 2px 0; }
        .meta-label { font-weight: bold; color: #0f172a; }
        .libelle-box { border: 1px solid #cbd5e1; background: #f8fafc; padding: 7px 10px; margin-bottom: 12px; font-size: 10.5px; }
        .items-table { width: 100%; border-collapse: collapse; margin-top: 6px; }
        .items-table th, .items-table td { border: 1px solid #94a3b8; padding: 6px 7px; }
        .items-table th { background: #e2e8f0; color: #0f172a; font-weight: bold; text-align: left; font-size: 10.5px; }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .totals-box { width: 48%; margin-left: auto; margin-top: 12px; border-collapse: collapse; }
        .totals-box td { border: 1px solid #cbd5e1; padding: 5px 8px; font-size: 10.5px; }
        .totals-box .grand td { background: #eff6ff; font-weight: bold; color: #1d4ed8; font-size: 12px; }
        .credit-reason { margin-top: 10px; border: 1px solid #f59e0b; background: #fffbeb; padding: 8px 10px; font-size: 10.5px; }
        .footer-note { margin-top: 18px; font-size: 10px; color: #475569; border-top: 1px solid #cbd5e1; padding-top: 8px; }
    </style>
</head>
<body>
    @php
        $typeOrder = [
            'piece' => 1,
            'consommable' => 2,
            'achat_sur_place' => 3,
            'sous_traitance' => 4,
            'main_oeuvre' => 5,
            'petite_fourniture' => 6,
        ];
        $sortedItems = $invoice->items->sortBy(fn ($item) => $typeOrder[$item->type] ?? 9)->values();
        $ownerDisplay = $invoice->owner_name ?: ($invoice->repairOrder?->owner_name ?: $invoice->repairOrder?->ownerCustomer?->name);
        $advance = (int) $invoice->deposit_deducted + (int) $invoice->paid_amount;
        $reliquat = $invoice->balanceDue();
        $docLabel = match ($invoice->type) {
            \App\Models\Invoice::TYPE_CREDIT_NOTE => 'AVOIR N°',
            \App\Models\Invoice::TYPE_PROFORMA => 'FACTURE PROFORMA N°',
            default => 'FACTURE N°',
        };
    @endphp

    <table class="top-header">
        <tr>
            <td style="width: 60%;">
                <div class="company-name">{{ $tenant->name }}</div>
                <div class="company-sub">
                    @if($invoice->agency?->name) {{ $invoice->agency->name }} @endif
                    @if($invoice->agency?->code) ({{ $invoice->agency->code }}) @endif
                    @if($tenant->city) · {{ $tenant->city }} @endif
                    @if($tenant->phone) · Tél : {{ $tenant->phone }} @endif
                </div>
            </td>
            <td style="width: 40%;">
                <div class="doc-title">{{ $docLabel }} {{ $invoice->invoice_number }}</div>
                <div class="doc-date"><strong>DATE :</strong> {{ $invoice->issued_at?->format('d/m/Y') ?? now()->format('d/m/Y') }}</div>
            </td>
        </tr>
    </table>

    <table class="meta-table">
        <tr>
            <td>
                <div class="meta-row"><span class="meta-label">DOIT :</span> {{ trim(($invoice->customer?->first_name ? $invoice->customer->first_name.' ' : '').($invoice->customer?->name ?? '')) }}</div>
                @if($invoice->billing_code)
                    <div class="meta-row"><span class="meta-label">CODE FACTURATION :</span> {{ $invoice->billing_code }}</div>
                @endif
                @if($ownerDisplay)
                    <div class="meta-row"><span class="meta-label">PROPRIÉTAIRE :</span> {{ $ownerDisplay }}</div>
                @endif
                <div class="meta-row"><span class="meta-label">DATE :</span> {{ $invoice->issued_at?->format('d/m/Y') ?? now()->format('d/m/Y') }}</div>
                <div class="meta-row"><span class="meta-label">N° Tél :</span> {{ $invoice->customer?->whatsapp_phone ?: ($invoice->customer?->phone ?? '—') }}</div>
                <div class="meta-row"><span class="meta-label">KILOMÉTRAGE :</span> {{ $invoice->vehicle?->mileage ? number_format($invoice->vehicle->mileage, 0, ',', ' ').' km' : '—' }}</div>
            </td>
            <td>
                <div class="meta-row"><span class="meta-label">AGENCE :</span> {{ $invoice->agency?->name ?? '—' }}</div>
                <div class="meta-row"><span class="meta-label">DÉSIGNATION (MARQUE) :</span> {{ $invoice->vehicle?->brand ?? '—' }}</div>
                <div class="meta-row"><span class="meta-label">TYPE (MODÈLE) :</span> {{ $invoice->vehicle?->model ?? '—' }}</div>
                <div class="meta-row"><span class="meta-label">CHÂSSIS (VIN) :</span> {{ $invoice->vehicle?->vin ?? '—' }}</div>
                <div class="meta-row"><span class="meta-label">IMMATRICULATION :</span> {{ $invoice->vehicle?->license_plate ?? '—' }}</div>
            </td>
        </tr>
    </table>

    @if($invoice->label)
        <div class="libelle-box">
            <strong>LIBELLÉ :</strong> {{ $invoice->label }}
        </div>
    @endif

    <table class="items-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 6%;">N°</th>
                <th style="width: 52%;">DÉSIGNATION</th>
                <th class="text-center" style="width: 10%;">QTÉ</th>
                <th class="text-right" style="width: 16%;">P.U (FCFA)</th>
                <th class="text-right" style="width: 16%;">TOTAL (FCFA)</th>
            </tr>
        </thead>
        <tbody>
            @foreach($sortedItems as $idx => $item)
            <tr>
                <td class="text-center">{{ $idx + 1 }}</td>
                <td>{{ $item->description }}</td>
                <td class="text-center">{{ $item->quantity }}</td>
                <td class="text-right">{{ number_format($item->unit_price, 0, ',', ' ') }}</td>
                <td class="text-right">{{ number_format($item->total_price, 0, ',', ' ') }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals-box">
        <tr>
            <td><strong>MONTANT TOTAL HORS TAXES</strong></td>
            <td class="text-right">{{ number_format($invoice->subtotal_ht, 0, ',', ' ') }} FCFA</td>
        </tr>
        @if((int) $invoice->discount_amount > 0)
        <tr>
            <td><strong>REMISE</strong></td>
            <td class="text-right">- {{ number_format($invoice->discount_amount, 0, ',', ' ') }} FCFA</td>
        </tr>
        @endif
        <tr>
            <td><strong>TVA ({{ $invoice->vat_rate }} %)</strong></td>
            <td class="text-right">{{ number_format($invoice->vat_amount, 0, ',', ' ') }} FCFA</td>
        </tr>
        <tr class="grand">
            <td>TOTAL TTC</td>
            <td class="text-right">{{ number_format($invoice->total_ttc, 0, ',', ' ') }} FCFA</td>
        </tr>
        @if($invoice->type !== \App\Models\Invoice::TYPE_CREDIT_NOTE)
        <tr>
            <td><strong>AVANCE</strong></td>
            <td class="text-right">{{ number_format($advance, 0, ',', ' ') }} FCFA</td>
        </tr>
        <tr>
            <td><strong>RELIQUAT</strong></td>
            <td class="text-right"><strong>{{ number_format($reliquat, 0, ',', ' ') }} FCFA</strong></td>
        </tr>
        @endif
    </table>

    @if($invoice->type === \App\Models\Invoice::TYPE_CREDIT_NOTE && $invoice->credit_note_reason)
        <div class="credit-reason">
            <strong>MOTIF DE L'AVOIR COMPTABLE :</strong> {{ $invoice->credit_note_reason }}
        </div>
    @endif

    <div class="footer-note">
        Arrêté le présent document à la somme de <strong>{{ number_format($invoice->total_ttc, 0, ',', ' ') }} FRANCS CFA</strong> TTC.
    </div>
</body>
</html>
