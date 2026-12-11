<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Ordre de Réparation {{ $order->order_number }}</title>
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
        .footer-note { margin-top: 18px; font-size: 10px; color: #475569; border-top: 1px solid #cbd5e1; padding-top: 8px; }
    </style>
</head>
<body>
    @php
        $ownerDisplay = $order->owner_name ?: $order->ownerCustomer?->name;
        $partsTotal = (int) $order->stockMovements->sum(fn ($mv) => abs((int) $mv->quantity) * (int) ($mv->part?->selling_price ?? 0));
        $laborLines = is_array($order->labor_lines) ? $order->labor_lines : [];
        $tstLines = is_array($order->tst_lines) ? $order->tst_lines : [];
        $astLines = is_array($order->ast_lines) ? $order->ast_lines : [];
        $laborTotal = (int) collect($laborLines)->sum(fn ($l) => (int) ($l['quantity'] ?? 1) * (int) ($l['unit_price'] ?? 0));
        $pfAmount = (int) round($laborTotal * 0.10);
        $tstTotal = (int) collect($tstLines)->sum(fn ($t) => (int) ($t['amount'] ?? 0));
        $astTotal = (int) collect($astLines)->sum(fn ($a) => (int) ($a['quantity'] ?? 1) * (int) ($a['unit_price'] ?? 0));
        $ht = $partsTotal + $tstTotal + $astTotal + $laborTotal + $pfAmount;
        $discount = (int) ($order->discount_amount ?? 0);
        $netHt = max(0, $ht - $discount);
        $vat = (int) round(($netHt * $vatRate) / 100);
        $ttc = $netHt + $vat;
        $statusLabel = $order->status === \App\Models\RepairOrder::STATUS_CLOSED ? 'CLÔTURÉ (NON FACTURÉ)' : strtoupper((string) $order->status);
    @endphp

    <table class="top-header">
        <tr>
            <td style="width: 58%;">
                <div class="company-name">{{ $tenant?->name ?? 'Garage' }}</div>
                <div class="company-sub">
                    @if($order->agency?->name) {{ $order->agency->name }} @endif
                    @if($order->agency?->code) ({{ $order->agency->code }}) @endif
                    @if($tenant?->city) · {{ $tenant->city }} @endif
                    @if($tenant?->phone) · Tél : {{ $tenant->phone }} @endif
                </div>
            </td>
            <td style="width: 42%;">
                <div class="doc-title">ORDRE DE RÉPARATION N° {{ $order->order_number }}</div>
                <div class="doc-date"><strong>DATE :</strong> {{ $order->created_at?->format('d/m/Y') ?? now()->format('d/m/Y') }} · <strong>STATUT :</strong> {{ $statusLabel }}</div>
            </td>
        </tr>
    </table>

    <table class="meta-table">
        <tr>
            <td>
                <div class="meta-row"><span class="meta-label">DOIT :</span> {{ $order->customer?->name ?? '—' }}</div>
                @if($order->customer?->billing_code)
                    <div class="meta-row"><span class="meta-label">CODE COMPTABLE :</span> {{ $order->customer->billing_code }}</div>
                @endif
                @if($ownerDisplay)
                    <div class="meta-row"><span class="meta-label">PROPRIÉTAIRE :</span> {{ $ownerDisplay }}</div>
                @endif
                <div class="meta-row"><span class="meta-label">DATE :</span> {{ $order->created_at?->format('d/m/Y') ?? now()->format('d/m/Y') }}</div>
                <div class="meta-row"><span class="meta-label">N° Tél :</span> {{ $order->customer?->whatsapp_phone ?: ($order->customer?->phone ?? '—') }}</div>
                <div class="meta-row"><span class="meta-label">KILOMÉTRAGE :</span> {{ $order->vehicle?->mileage ? number_format($order->vehicle->mileage, 0, ',', ' ').' km' : '—' }}</div>
            </td>
            <td>
                <div class="meta-row"><span class="meta-label">AGENCE :</span> {{ $order->agency?->name ?? '—' }}</div>
                <div class="meta-row"><span class="meta-label">DÉSIGNATION (MARQUE) :</span> {{ $order->vehicle?->brand ?? '—' }}</div>
                <div class="meta-row"><span class="meta-label">TYPE (MODÈLE) :</span> {{ $order->vehicle?->model ?? '—' }}</div>
                <div class="meta-row"><span class="meta-label">CHÂSSIS (VIN) :</span> {{ $order->vehicle?->vin ?? '—' }}</div>
                <div class="meta-row"><span class="meta-label">IMMATRICULATION :</span> {{ $order->vehicle?->license_plate ?? '—' }}</div>
            </td>
        </tr>
    </table>

    @if($order->work_description)
        <div class="libelle-box">
            <strong>LIBELLÉ DES TRAVAUX :</strong><br>
            {!! nl2br(e($order->work_description)) !!}
        </div>
    @elseif($order->customer_complaint)
        <div class="libelle-box">
            <strong>RESSENTI / PLAINTE CLIENT :</strong> {{ $order->customer_complaint }}
        </div>
    @endif

    <table class="items-table">
        <thead>
            <tr>
                <th style="width: 8%;">N°</th>
                <th>DÉSIGNATION</th>
                <th class="text-center" style="width: 10%;">QTÉ</th>
                <th class="text-right" style="width: 18%;">P.U (FCFA)</th>
                <th class="text-right" style="width: 20%;">TOTAL (FCFA)</th>
            </tr>
        </thead>
        <tbody>
            @foreach($order->stockMovements as $idx => $mv)
                @php $qty = abs((int) ($mv->quantity ?: 1)); $pu = (int) ($mv->part?->selling_price ?? 0); @endphp
                <tr>
                    <td>P{{ $idx + 1 }}</td>
                    <td>{{ $mv->part?->name ?? 'Pièce' }} @if($mv->part?->sku) ({{ $mv->part->sku }}) @endif</td>
                    <td class="text-center">{{ $qty }}</td>
                    <td class="text-right">{{ number_format($pu, 0, ',', ' ') }}</td>
                    <td class="text-right">{{ number_format($qty * $pu, 0, ',', ' ') }}</td>
                </tr>
            @endforeach
            @foreach($tstLines as $idx => $tst)
                <tr>
                    <td>TST{{ $idx + 1 }}</td>
                    <td>{{ $tst['description'] ?? 'Travaux sous-traités' }} @if(!empty($tst['subcontractor_name'])) — {{ $tst['subcontractor_name'] }} @endif</td>
                    <td class="text-center">1</td>
                    <td class="text-right">{{ number_format((int) ($tst['amount'] ?? 0), 0, ',', ' ') }}</td>
                    <td class="text-right">{{ number_format((int) ($tst['amount'] ?? 0), 0, ',', ' ') }}</td>
                </tr>
            @endforeach
            @foreach($astLines as $idx => $ast)
                @php $qty = (int) ($ast['quantity'] ?? 1); $pu = (int) ($ast['unit_price'] ?? 0); @endphp
                <tr>
                    <td>AST{{ $idx + 1 }}</td>
                    <td>{{ $ast['description'] ?? 'Achat sur place' }}</td>
                    <td class="text-center">{{ $qty }}</td>
                    <td class="text-right">{{ number_format($pu, 0, ',', ' ') }}</td>
                    <td class="text-right">{{ number_format($qty * $pu, 0, ',', ' ') }}</td>
                </tr>
            @endforeach
            @foreach($laborLines as $idx => $lab)
                @php $qty = (int) ($lab['quantity'] ?? 1); $pu = (int) ($lab['unit_price'] ?? 0); @endphp
                <tr>
                    <td>MO{{ $idx + 1 }}</td>
                    <td>{{ $lab['description'] ?? 'Main-d\'œuvre' }}</td>
                    <td class="text-center">{{ $qty }}</td>
                    <td class="text-right">{{ number_format($pu, 0, ',', ' ') }}</td>
                    <td class="text-right">{{ number_format($qty * $pu, 0, ',', ' ') }}</td>
                </tr>
            @endforeach
            @if($pfAmount > 0)
                <tr>
                    <td>PF</td>
                    <td><strong>PF (Petite Fourniture — 10% M.O.)</strong></td>
                    <td class="text-center">1</td>
                    <td class="text-right">{{ number_format($pfAmount, 0, ',', ' ') }}</td>
                    <td class="text-right"><strong>{{ number_format($pfAmount, 0, ',', ' ') }}</strong></td>
                </tr>
            @endif
        </tbody>
    </table>

    <table class="totals-box">
        <tr>
            <td><strong>TOTAL HORS TAXES</strong></td>
            <td class="text-right">{{ number_format($ht, 0, ',', ' ') }} FCFA</td>
        </tr>
        @if($discount > 0)
            <tr>
                <td>Remise</td>
                <td class="text-right">-{{ number_format($discount, 0, ',', ' ') }} FCFA</td>
            </tr>
        @endif
        <tr>
            <td>TVA ({{ $vatRate }}%)</td>
            <td class="text-right">{{ number_format($vat, 0, ',', ' ') }} FCFA</td>
        </tr>
        <tr class="grand">
            <td>TOTAL TTC ESTIMÉ</td>
            <td class="text-right">{{ number_format($ttc, 0, ',', ' ') }} FCFA</td>
        </tr>
    </table>

    <div class="footer-note">
        Document d'Ordre de Réparation (aperçu avant facturation). Ne tient pas lieu de facture définitive.
    </div>
</body>
</html>
