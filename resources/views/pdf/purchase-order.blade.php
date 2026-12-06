<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Bon de commande {{ $purchaseOrder->po_number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1e293b; margin: 20px; }
        .top-header { width: 100%; border-bottom: 2px solid #0f172a; padding-bottom: 10px; margin-bottom: 12px; }
        .top-header td { border: none; padding: 0; vertical-align: top; }
        .company-name { font-size: 16px; font-weight: bold; color: #0f172a; text-transform: uppercase; }
        .doc-title { text-align: right; font-size: 14px; font-weight: bold; color: #1d4ed8; }
        .meta { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .meta td { border: 1px solid #cbd5e1; padding: 7px 9px; width: 50%; vertical-align: top; }
        .items { width: 100%; border-collapse: collapse; }
        .items th, .items td { border: 1px solid #94a3b8; padding: 6px 8px; }
        .items th { background: #e2e8f0; text-align: left; }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .total-row { margin-top: 12px; text-align: right; font-size: 13px; font-weight: bold; color: #1d4ed8; }
        .signatures { width: 100%; margin-top: 32px; border-collapse: collapse; }
        .signatures td { width: 50%; border: 1px solid #cbd5e1; height: 80px; padding: 8px; vertical-align: top; font-size: 10px; }
    </style>
</head>
<body>
    <table class="top-header">
        <tr>
            <td style="width: 60%;">
                <div class="company-name">{{ $tenant->name ?? 'Garage' }}</div>
                <div style="font-size: 10px; color: #475569;">
                    {{ $purchaseOrder->agency?->name }} @if($tenant?->city) · {{ $tenant->city }} @endif
                    @if($tenant?->phone) · Tél : {{ $tenant->phone }} @endif
                </div>
            </td>
            <td style="width: 40%;">
                <div class="doc-title">BON DE COMMANDE N° {{ $purchaseOrder->po_number }}</div>
                <div style="text-align: right; font-size: 10.5px;">Date : {{ $purchaseOrder->ordered_at?->format('d/m/Y') ?? now()->format('d/m/Y') }}</div>
            </td>
        </tr>
    </table>

    <table class="meta">
        <tr>
            <td>
                <strong>Fournisseur :</strong> {{ $purchaseOrder->supplier?->name ?? $purchaseOrder->supplier_name ?? '—' }}<br>
                <strong>Contact :</strong> {{ $purchaseOrder->supplier?->phone ?? $purchaseOrder->supplier_contact ?? '—' }}<br>
                @if($purchaseOrder->supplier?->email)
                    <strong>E-mail :</strong> {{ $purchaseOrder->supplier->email }}
                @endif
            </td>
            <td>
                <strong>Agence destinataire :</strong> {{ $purchaseOrder->agency?->name ?? '—' }}<br>
                <strong>Statut :</strong> {{ strtoupper($purchaseOrder->status) }}<br>
                <strong>Livraison souhaitée :</strong> {{ $purchaseOrder->expected_at?->format('d/m/Y') ?? 'Dès que possible' }}
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th class="text-center" style="width: 7%;">N°</th>
                <th style="width: 48%;">Désignation / Référence</th>
                <th class="text-center" style="width: 11%;">Qté</th>
                <th class="text-right" style="width: 17%;">Coût U. (FCFA)</th>
                <th class="text-right" style="width: 17%;">Total (FCFA)</th>
            </tr>
        </thead>
        <tbody>
            @foreach($purchaseOrder->items as $idx => $item)
            <tr>
                <td class="text-center">{{ $idx + 1 }}</td>
                <td>{{ $item->description }}</td>
                <td class="text-center">{{ $item->quantity_ordered }}</td>
                <td class="text-right">{{ number_format($item->unit_cost, 0, ',', ' ') }}</td>
                <td class="text-right">{{ number_format($item->quantity_ordered * $item->unit_cost, 0, ',', ' ') }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    <div class="total-row">
        TOTAL COMMANDE : {{ number_format($purchaseOrder->total_amount, 0, ',', ' ') }} FCFA
    </div>

    <table class="signatures">
        <tr>
            <td><strong>Visa &amp; Signature Responsable Achats / Direction</strong></td>
            <td><strong>Cachet &amp; Signature Fournisseur (Bon pour accord)</strong></td>
        </tr>
    </table>
</body>
</html>
