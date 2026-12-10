<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Fiche de Réception #{{ $reception->id }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1e293b; margin: 20px; }
        .top-header { width: 100%; border-bottom: 2px solid #0f172a; padding-bottom: 10px; margin-bottom: 12px; }
        .top-header td { border: none; padding: 0; vertical-align: top; }
        .company-name { font-size: 16px; font-weight: bold; color: #0f172a; text-transform: uppercase; }
        .company-sub { font-size: 10px; color: #475569; margin-top: 2px; }
        .doc-title { text-align: right; font-size: 14px; font-weight: bold; color: #1d4ed8; }
        .doc-date { text-align: right; font-size: 10.5px; color: #334155; margin-top: 4px; }
        .meta-table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .meta-table td { border: 1px solid #cbd5e1; padding: 6px 8px; vertical-align: top; width: 50%; font-size: 10.5px; }
        .meta-row { margin: 3px 0; }
        .meta-label { font-weight: bold; color: #0f172a; }
        .section-box { border: 1px solid #cbd5e1; background: #f8fafc; padding: 8px 10px; margin-bottom: 10px; font-size: 10.5px; }
        .section-title { font-weight: bold; color: #0f172a; margin-bottom: 4px; text-transform: uppercase; font-size: 10px; }
        .sign-table { width: 100%; border-collapse: collapse; margin-top: 24px; }
        .sign-table td { width: 50%; border: 1px solid #cbd5e1; padding: 10px; height: 70px; vertical-align: top; font-size: 10px; }
    </style>
</head>
<body>
    @php
        $ownerDisplay = $reception->owner_name ?: $reception->ownerCustomer?->name;
    @endphp

    <table class="top-header">
        <tr>
            <td style="width: 60%;">
                <div class="company-name">{{ $tenant?->name ?? 'Garage' }}</div>
                <div class="company-sub">
                    @if($reception->agency?->name) {{ $reception->agency->name }} @endif
                    @if($tenant?->city) · {{ $tenant->city }} @endif
                    @if($tenant?->phone) · Tél : {{ $tenant->phone }} @endif
                </div>
            </td>
            <td style="width: 40%;">
                <div class="doc-title">FICHE DE RÉCEPTION N° REC-{{ str_pad((string) $reception->id, 5, '0', STR_PAD_LEFT) }}</div>
                <div class="doc-date"><strong>DATE D'ENTRÉE :</strong> {{ $reception->received_at?->format('d/m/Y à H:i') ?? now()->format('d/m/Y H:i') }}</div>
            </td>
        </tr>
    </table>

    <table class="meta-table">
        <tr>
            <td>
                <div class="meta-row"><span class="meta-label">CLIENT FACTURÉ (DOIT) :</span> {{ $reception->customer?->name ?? '—' }}</div>
                @if($reception->customer?->billing_code)
                    <div class="meta-row"><span class="meta-label">COMPTE COMPTABLE :</span> {{ $reception->customer->billing_code }}</div>
                @endif
                <div class="meta-row"><span class="meta-label">TÉLÉPHONE :</span> {{ $reception->customer?->phone ?? '—' }}</div>
                @if($ownerDisplay)
                    <div class="meta-row"><span class="meta-label">PROPRIÉTAIRE DU VÉHICULE :</span> {{ $ownerDisplay }}</div>
                @endif
            </td>
            <td>
                <div class="meta-row"><span class="meta-label">IMMATRICULATION :</span> {{ $reception->vehicle?->license_plate ?? '—' }}</div>
                <div class="meta-row"><span class="meta-label">MARQUE / MODÈLE :</span> {{ trim(($reception->vehicle?->brand ?? '').' '.($reception->vehicle?->model ?? '')) ?: '—' }}</div>
                <div class="meta-row"><span class="meta-label">N° CHÂSSIS (VIN) :</span> {{ $reception->vehicle?->vin ?? '—' }}</div>
                <div class="meta-row"><span class="meta-label">KILOMÉTRAGE ENTRÉE :</span> {{ number_format((int) ($reception->mileage_in ?? 0), 0, ',', ' ') }} km · <strong>Carburant :</strong> {{ (int) ($reception->fuel_level ?? 0) }}%</div>
            </td>
        </tr>
    </table>

    <div class="section-box">
        <div class="section-title">Motif de visite &amp; Observations d'entrée</div>
        <div><strong>Motif :</strong> {{ strtoupper((string) ($reception->visit_reason ?? '—')) }}</div>
        @if($reception->estimated_exit_at)
            <div><strong>Sortie prévue :</strong> {{ $reception->estimated_exit_at->format('d/m/Y à H:i') }}</div>
        @endif
        @if($reception->belongings_left)
            <div style="margin-top: 4px;"><strong>Objets laissés dans le véhicule :</strong> {{ $reception->belongings_left }}</div>
        @endif
        @if($reception->notes)
            <div style="margin-top: 4px;"><strong>Notes / Symptômes :</strong> {{ $reception->notes }}</div>
        @endif
    </div>

    @if(!empty($reception->dashboard_warnings))
        <div class="section-box">
            <div class="section-title">Voyants tableau de bord allumés</div>
            <div>{{ implode(', ', (array) $reception->dashboard_warnings) }}</div>
        </div>
    @endif

    <table class="sign-table">
        <tr>
            <td><strong>Réceptionné par :</strong> {{ $reception->receiver?->name ?? 'Atelier' }}</td>
            <td><strong>Signature Client / Déposant :</strong></td>
        </tr>
    </table>
</body>
</html>
