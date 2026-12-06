<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Rapport d'Inspection #{{ $inspection->id }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1e293b; margin: 20px; }
        .header { border-bottom: 2px solid #0f172a; padding-bottom: 10px; margin-bottom: 12px; }
        .header h2 { margin: 0 0 4px; color: #0f172a; }
        .meta { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .meta td { border: 1px solid #cbd5e1; padding: 6px 8px; width: 50%; vertical-align: top; }
        table.checklist { width: 100%; border-collapse: collapse; }
        table.checklist th, table.checklist td { border: 1px solid #94a3b8; padding: 6px 8px; text-align: left; }
        table.checklist th { background: #e2e8f0; }
        .badge-ok { color: #15803d; font-weight: bold; }
        .badge-warn { color: #b45309; font-weight: bold; }
        .badge-urgent { color: #b91c1c; font-weight: bold; }
        .notes { margin-top: 12px; border: 1px solid #cbd5e1; background: #f8fafc; padding: 8px 10px; }
    </style>
</head>
<body>
    <div class="header">
        <h2>{{ $tenant->name ?? 'Garage' }} — Rapport d'Inspection &amp; Pré-Contrôle Technique</h2>
        <div>Édité le {{ $inspection->created_at?->format('d/m/Y à H:i') ?? now()->format('d/m/Y H:i') }}
            @if($inspection->inspector) · Contrôleur : {{ $inspection->inspector->name }} @endif
        </div>
    </div>

    <table class="meta">
        <tr>
            <td>
                <strong>Client :</strong> {{ $inspection->customer?->name ?? '—' }}<br>
                <strong>Téléphone :</strong> {{ $inspection->customer?->whatsapp_phone ?: ($inspection->customer?->phone ?? '—') }}<br>
                <strong>N° OR :</strong> {{ $inspection->repairOrder?->order_number ?? '—' }}
            </td>
            <td>
                <strong>Véhicule :</strong> {{ $inspection->vehicle?->brand ?? '—' }} {{ $inspection->vehicle?->model ?? '' }}<br>
                <strong>Immatriculation :</strong> {{ $inspection->vehicle?->license_plate ?? '—' }}<br>
                <strong>Agence :</strong> {{ $inspection->agency?->name ?? '—' }}
            </td>
        </tr>
    </table>

    <table class="checklist">
        <thead>
            <tr>
                <th style="width: 20%;">Catégorie</th>
                <th style="width: 38%;">Point contrôlé</th>
                <th style="width: 14%;">État</th>
                <th style="width: 28%;">Observations</th>
            </tr>
        </thead>
        <tbody>
            @foreach(($inspection->checklist ?? []) as $row)
            <tr>
                <td>{{ $row['category'] ?? '' }}</td>
                <td>{{ $row['item'] ?? '' }}</td>
                <td>
                    @if(($row['state'] ?? '') === 'ok')
                        <span class="badge-ok">OK</span>
                    @elseif(($row['state'] ?? '') === 'attention')
                        <span class="badge-warn">À surveiller</span>
                    @else
                        <span class="badge-urgent">Urgent</span>
                    @endif
                </td>
                <td>{{ $row['note'] ?? '—' }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>

    @if($inspection->summary_notes)
        <div class="notes">
            <strong>Conclusion générale :</strong><br>
            {{ $inspection->summary_notes }}
        </div>
    @endif
</body>
</html>
