<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Devis {{ $quote->quote_number }} (v{{ $quote->version }})</title>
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
        .items-table th { background: #e2e8f0; color: #0f172a; font-weight: bold; text-align: left; font-size: 10px; }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .declined-row { color: #94a3b8; text-decoration: line-through; background: #f8fafc; }
        .legend { margin-top: 6px; font-size: 9.5px; color: #475569; }
        .totals-box { width: 48%; margin-left: auto; margin-top: 12px; border-collapse: collapse; }
        .totals-box td { border: 1px solid #cbd5e1; padding: 5px 8px; font-size: 10.5px; }
        .totals-box .grand td { background: #eff6ff; font-weight: bold; color: #1d4ed8; font-size: 12px; }
        .signature-box {
            margin-top: 20px;
            border: 1.5px solid #16a34a;
            background: #f0fdf4;
            border-radius: 6px;
            padding: 10px 12px;
        }
        .signature-title { font-weight: bold; color: #15803d; margin-bottom: 5px; font-size: 11.5px; }
        .signature-meta { font-size: 10px; color: #334155; margin: 2px 0; }
        .signature-img {
            margin-top: 8px;
            border: 1px solid #cbd5e1;
            background: #ffffff;
            padding: 4px 8px;
            max-height: 76px;
            max-width: 240px;
        }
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
        $sortedItems = $quote->items->sortBy(fn ($item) => $typeOrder[$item->type] ?? 9)->values();
        $ownerDisplay = $quote->owner_name ?: $quote->ownerCustomer?->name;
    @endphp

    <table class="top-header">
        <tr>
            <td style="width: 60%;">
                <div class="company-name">{{ $tenant->name }}</div>
                <div class="company-sub">
                    @if($quote->agency?->name) {{ $quote->agency->name }} @endif
                    @if($quote->agency?->code) ({{ $quote->agency->code }}) @endif
                    @if($tenant->city) · {{ $tenant->city }} @endif
                    @if($tenant->phone) · Tél : {{ $tenant->phone }} @endif
                </div>
            </td>
            <td style="width: 40%;">
                <div class="doc-title">DEVIS N° {{ $quote->quote_number }} (v{{ $quote->version }})</div>
                <div class="doc-date"><strong>DATE :</strong> {{ $quote->created_at?->format('d/m/Y') ?? now()->format('d/m/Y') }}</div>
                @if($quote->valid_until)
                    <div class="doc-date"><strong>VALIDITÉ :</strong> {{ $quote->valid_until->format('d/m/Y') }}</div>
                @endif
            </td>
        </tr>
    </table>

    <table class="meta-table">
        <tr>
            <td>
                <div class="meta-row"><span class="meta-label">DOIT :</span> {{ trim(($quote->customer?->first_name ? $quote->customer->first_name.' ' : '').($quote->customer?->name ?? '')) }}</div>
                @if($quote->customer?->billing_code)
                    <div class="meta-row"><span class="meta-label">CODE FACTURATION :</span> {{ $quote->customer->billing_code }}</div>
                @endif
                @if($ownerDisplay)
                    <div class="meta-row"><span class="meta-label">PROPRIÉTAIRE :</span> {{ $ownerDisplay }}</div>
                @endif
                <div class="meta-row"><span class="meta-label">DATE :</span> {{ $quote->created_at?->format('d/m/Y') ?? now()->format('d/m/Y') }}</div>
                <div class="meta-row"><span class="meta-label">N° Tél :</span> {{ $quote->customer?->whatsapp_phone ?: ($quote->customer?->phone ?? '—') }}</div>
                <div class="meta-row"><span class="meta-label">KILOMÉTRAGE :</span> {{ $quote->vehicle?->mileage ? number_format($quote->vehicle->mileage, 0, ',', ' ').' km' : '—' }}</div>
            </td>
            <td>
                <div class="meta-row"><span class="meta-label">AGENCE :</span> {{ $quote->agency?->name ?? '—' }}</div>
                <div class="meta-row"><span class="meta-label">DÉSIGNATION (MARQUE) :</span> {{ $quote->vehicle?->brand ?? '—' }}</div>
                <div class="meta-row"><span class="meta-label">TYPE (MODÈLE) :</span> {{ $quote->vehicle?->model ?? '—' }}</div>
                <div class="meta-row"><span class="meta-label">CHÂSSIS (VIN) :</span> {{ $quote->vehicle?->vin ?? '—' }}</div>
                <div class="meta-row"><span class="meta-label">IMMATRICULATION :</span> {{ $quote->vehicle?->license_plate ?? '—' }}</div>
            </td>
        </tr>
    </table>

    @if($quote->label)
        <div class="libelle-box">
            <strong>LIBELLÉ :</strong> {{ $quote->label }}
        </div>
    @endif

    <table class="items-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 6%;">N°</th>
                <th style="width: 44%;">DÉSIGNATION</th>
                <th class="text-center" style="width: 8%;">STATUT</th>
                <th class="text-center" style="width: 10%;">QTÉ</th>
                <th class="text-right" style="width: 16%;">P.U (FCFA)</th>
                <th class="text-right" style="width: 16%;">TOTAL (FCFA)</th>
            </tr>
        </thead>
        <tbody>
            @foreach($sortedItems as $idx => $item)
            <tr class="{{ $item->is_accepted === false ? 'declined-row' : '' }}">
                <td class="text-center">{{ $idx + 1 }}</td>
                <td>
                    {{ $item->description }}
                    @if($item->is_accepted === false)
                        <em>(Non retenu par le client)</em>
                    @endif
                </td>
                <td class="text-center"><strong>{{ $item->availability_status ?? 'D' }}</strong></td>
                <td class="text-center">{{ $item->quantity }}</td>
                <td class="text-right">{{ number_format($item->unit_price, 0, ',', ' ') }}</td>
                <td class="text-right">{{ number_format($item->total_price, 0, ',', ' ') }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <div class="legend">
        <strong>Légende statut :</strong> D = Disponible · EC = En commande · T = Travaux / Tolérance · N = Non disponible
    </div>

    <table class="totals-box">
        <tr>
            <td><strong>MONTANT TOTAL HORS TAXES</strong></td>
            <td class="text-right">{{ number_format($quote->subtotal_ht, 0, ',', ' ') }} FCFA</td>
        </tr>
        @if((int) $quote->discount_amount > 0)
        <tr>
            <td><strong>REMISE</strong></td>
            <td class="text-right">- {{ number_format($quote->discount_amount, 0, ',', ' ') }} FCFA</td>
        </tr>
        @endif
        <tr>
            <td><strong>TVA ({{ $quote->vat_rate }} %)</strong></td>
            <td class="text-right">{{ number_format($quote->vat_amount, 0, ',', ' ') }} FCFA</td>
        </tr>
        <tr class="grand">
            <td>TOTAL TTC</td>
            <td class="text-right">{{ number_format($quote->total_ttc, 0, ',', ' ') }} FCFA</td>
        </tr>
    </table>

    @if($quote->notes)
        <p style="margin-top: 10px;"><strong>Notes :</strong> {{ $quote->notes }}</p>
    @endif

    @if($quote->signed_at)
        <div class="signature-box">
            <div class="signature-title">
                BON POUR ACCORD — {{ $quote->status === \App\Models\Quote::STATUS_PARTIALLY_ACCEPTED ? 'VALIDATION PARTIELLE' : 'VALIDÉ' }}@if(!empty($signatureDataUri)) &amp; SIGNÉ ÉLECTRONIQUEMENT @else ÉLECTRONIQUEMENT @endif
            </div>
            <p class="signature-meta">
                <strong>Signataire :</strong> {{ $quote->signed_by_name ?: trim(($quote->customer?->first_name ? $quote->customer->first_name.' ' : '').($quote->customer?->name ?? 'Client')) }}
            </p>
            <p class="signature-meta">
                <strong>Date :</strong> {{ $quote->signed_at->format('d/m/Y à H:i') }} @if($quote->signed_ip) · <strong>IP :</strong> {{ $quote->signed_ip }} @endif
            </p>
            @if(!empty($signatureDataUri))
                <img src="{{ $signatureDataUri }}" alt="Signature client" class="signature-img" />
            @endif
        </div>
    @endif
</body>
</html>
