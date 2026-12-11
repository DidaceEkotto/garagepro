<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Fiche de Réception #{{ $reception->id }}</title>
    <style>
        @page { margin: 14px 18px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9.5px; color: #111827; margin: 0; }
        .top-header { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
        .top-header td { vertical-align: middle; padding: 2px 0; }
        .company-name { font-size: 14px; font-weight: bold; color: #0f172a; text-transform: uppercase; }
        .company-sub { font-size: 8.5px; color: #475569; margin-top: 2px; }
        .banner-title {
            background: #1e293b;
            color: #ffffff;
            font-weight: bold;
            font-size: 10.5px;
            padding: 5px 10px;
            text-align: center;
            letter-spacing: 0.4px;
        }
        .info-grid { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
        .info-grid td { border: 1px solid #cbd5e1; padding: 4px 7px; vertical-align: top; width: 50%; }
        .info-row { margin: 1.5px 0; }
        .lbl { font-weight: bold; color: #0f172a; }
        .decl-box { border: 1px solid #94a3b8; background: #f8fafc; padding: 5px 8px; margin-bottom: 7px; }
        .mid-table { width: 100%; border-collapse: collapse; margin-bottom: 7px; }
        .mid-table > tbody > tr > td { vertical-align: top; padding: 0; }
        .diagram-box { border: 1px solid #cbd5e1; padding: 6px; text-align: center; background: #ffffff; }
        .sub-table { width: 100%; border-collapse: collapse; font-size: 8.5px; }
        .sub-table th, .sub-table td { border: 1px solid #64748b; padding: 3px 5px; text-align: center; }
        .sub-table th { background: #e2e8f0; font-weight: bold; }
        .legend-box { border: 1px solid #cbd5e1; padding: 5px 7px; background: #f8fafc; margin-top: 5px; font-size: 8.5px; }
        .checklist-table { width: 100%; border-collapse: collapse; margin-bottom: 7px; font-size: 8.3px; }
        .checklist-table th { background: #1e293b; color: #ffffff; padding: 3px 5px; text-align: left; font-size: 8.5px; }
        .checklist-table td { border: 1px solid #cbd5e1; padding: 2px 4px; }
        .chk { display: inline-block; width: 9px; height: 9px; border: 1px solid #334155; text-align: center; line-height: 9px; font-size: 8px; }
        .chk-on { background: #0f172a; color: #ffffff; font-weight: bold; }
        .bottom-table { width: 100%; border-collapse: collapse; }
        .bottom-table td { vertical-align: top; padding: 0; }
        .fuel-box { border: 1px solid #cbd5e1; padding: 5px 8px; background: #f8fafc; text-align: center; }
        .fuel-bar { width: 100%; height: 10px; border: 1px solid #334155; background: #e2e8f0; margin: 4px 0; }
        .fuel-fill { height: 10px; background: #1d4ed8; }
        .visa-table { width: 100%; border-collapse: collapse; }
        .visa-table th { background: #e2e8f0; border: 1px solid #64748b; padding: 3px 6px; font-size: 8.5px; text-align: center; }
        .visa-table td { border: 1px solid #64748b; height: 48px; padding: 4px 6px; vertical-align: top; font-size: 8.5px; width: 50%; }
    </style>
</head>
<body>
    @php
        $ownerDisplay = $reception->owner_name ?: $reception->ownerCustomer?->name;
        $belongingsText = mb_strtolower((string) ($reception->belongings_left ?? ''));
        $hasBelonging = fn (string $needle) => $belongingsText !== '' && str_contains($belongingsText, mb_strtolower($needle));
        $warnings = array_map('mb_strtolower', (array) ($reception->dashboard_warnings ?? []));
        $fuelPct = max(0, min(100, (int) ($reception->fuel_level ?? 0)));

        $col1Items = [
            ['Clé électronique', false],
            ['Boîtier télécommande', false],
            ['Porte-clés', false],
            ['Rétro intérieur', true],
            ['Pare-soleil gauche / droit', true],
            ['Cric', $hasBelonging('Cric')],
            ['Manivelle & Clé de roue', $hasBelonging('Clé de roue')],
            ['Carte grise / Dossier', $hasBelonging('Carte grise')],
        ];
        $col2Items = [
            ['Carnet d\'entretien', false],
            ['Manuel utilisateur', false],
            ['Autoradio / Façades', false],
            ['Trousse à outils', false],
            ['Roue de secours', $hasBelonging('Roue de secours')],
            ['Triangle signalisation', $hasBelonging('Triangle')],
            ['Clé antivol', $hasBelonging('antivol')],
            ['Enjoliveurs / Écrous', false],
        ];
        $col3Items = [
            ['Allume-cigare', false],
            ['Tapis avant / arrière', false],
            ['Boîte pharmacie', false],
            ['Extincteur', $hasBelonging('Extincteur')],
            ['Avertisseur sonore (Klaxon)', false],
            ['Rétroviseurs ext. (G & D)', true],
            ['Bouchon réservoir', true],
            ['Pare-brise sans impact', !in_array('pare-brise', $warnings, true)],
        ];
    @endphp

    <table class="top-header">
        <tr>
            <td style="width: 55%;">
                <div class="company-name">{{ $tenant?->name ?? 'Garage' }}</div>
                <div class="company-sub">
                    @if($reception->agency?->name) {{ $reception->agency->name }} @endif
                    @if($tenant?->city) · {{ $tenant->city }} @endif
                    @if($tenant?->phone) · Tél : {{ $tenant->phone }} @endif
                    @if($tenant?->email) · {{ $tenant->email }} @endif
                </div>
            </td>
            <td style="width: 45%;">
                <div class="banner-title">FICHE DE RÉCEPTION N° REC-{{ str_pad((string) $reception->id, 5, '0', STR_PAD_LEFT) }}</div>
            </td>
        </tr>
    </table>

    <table class="info-grid">
        <tr>
            <td>
                <div class="info-row"><span class="lbl">Nom / Client (DOIT) :</span> {{ $reception->customer?->name ?? '—' }}</div>
                @if($ownerDisplay)
                    <div class="info-row"><span class="lbl">Propriétaire véhicule :</span> {{ $ownerDisplay }}</div>
                @endif
                <div class="info-row"><span class="lbl">E-mail :</span> {{ $reception->customer?->email ?? '—' }}</div>
                <div class="info-row"><span class="lbl">Tél :</span> {{ $reception->customer?->whatsapp_phone ?: ($reception->customer?->phone ?? '—') }}</div>
                <div class="info-row"><span class="lbl">Date d'entrée :</span> {{ $reception->received_at?->format('d/m/Y à H:i') ?? now()->format('d/m/Y H:i') }}</div>
            </td>
            <td>
                <div class="info-row"><span class="lbl">Marque :</span> {{ $reception->vehicle?->brand ?? '—' }}</div>
                <div class="info-row"><span class="lbl">Type / Modèle :</span> {{ $reception->vehicle?->model ?? '—' }}</div>
                <div class="info-row"><span class="lbl">Immatriculation :</span> {{ $reception->vehicle?->license_plate ?? '—' }}</div>
                <div class="info-row"><span class="lbl">Châssis (VIN) :</span> {{ $reception->vehicle?->vin ?? '—' }}</div>
                <div class="info-row"><span class="lbl">Kilométrage :</span> {{ number_format((int) ($reception->mileage_in ?? 0), 0, ',', ' ') }} km</div>
            </td>
        </tr>
    </table>

    <div class="decl-box">
        <span class="lbl">Déclaration client ({{ strtoupper((string) ($reception->visit_reason ?? 'ENTREE')) }}) :</span>
        {{ $reception->notes ?: 'Aucune remarque particulière signalée à la réception.' }}
        @if($reception->belongings_left)
            <br><span class="lbl">Éléments / Objets notés à bord :</span> {{ $reception->belongings_left }}
        @endif
    </div>

    <table class="mid-table">
        <tr>
            <td style="width: 54%; padding-right: 6px;">
                <div class="diagram-box">
                    <div style="font-weight: bold; font-size: 8.5px; margin-bottom: 4px; text-transform: uppercase;">Constat Extérieur / Tour de caisse</div>
                    <table style="width: 100%; border-collapse: collapse; font-size: 8px; margin-bottom: 4px;">
                        <tr>
                            <td style="border: 1px dashed #94a3b8; height: 24px; width: 33%;">Avant Gauche</td>
                            <td style="border: 1px solid #334155; height: 24px; width: 34%; background: #f1f5f9;"><strong>AVANT / CAPOT</strong></td>
                            <td style="border: 1px dashed #94a3b8; height: 24px; width: 33%;">Avant Droit</td>
                        </tr>
                        <tr>
                            <td style="border: 1px dashed #94a3b8; height: 34px;">Latéral Gauche<br>(Portes / Aile)</td>
                            <td style="border: 1px solid #334155; height: 34px; background: #e2e8f0;"><strong>TOIT / PARE-BRISE</strong></td>
                            <td style="border: 1px dashed #94a3b8; height: 34px;">Latéral Droit<br>(Portes / Aile)</td>
                        </tr>
                        <tr>
                            <td style="border: 1px dashed #94a3b8; height: 24px;">Arrière Gauche</td>
                            <td style="border: 1px solid #334155; height: 24px; background: #f1f5f9;"><strong>ARRIÈRE / COFFRE</strong></td>
                            <td style="border: 1px dashed #94a3b8; height: 24px;">Arrière Droit</td>
                        </tr>
                    </table>
                    @if(!empty($reception->damage_markers))
                        <div style="font-size: 8px; color: #b91c1c; font-weight: bold;">
                            {{ count((array) $reception->damage_markers) }} point(s) d'avarie relevé(s) sur la fiche numérique.
                        </div>
                    @else
                        <div style="font-size: 8px; color: #475569;">Marquer manuellement tout choc/rayure si besoin ci-dessus.</div>
                    @endif
                </div>
            </td>
            <td style="width: 46%; padding-left: 4px;">
                <table class="sub-table">
                    <thead>
                        <tr>
                            <th colspan="2">Pneumatique</th>
                            <th colspan="2">Phares / Feux</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td><strong>AVD %</strong></td>
                            <td>&nbsp;&nbsp;&nbsp;&nbsp;</td>
                            <td><strong>D</strong></td>
                            <td>Oui [ ] &nbsp; Non [ ]</td>
                        </tr>
                        <tr>
                            <td><strong>AVG %</strong></td>
                            <td>&nbsp;&nbsp;&nbsp;&nbsp;</td>
                            <td><strong>G</strong></td>
                            <td>Oui [ ] &nbsp; Non [ ]</td>
                        </tr>
                        <tr>
                            <td><strong>ARD %</strong></td>
                            <td>&nbsp;&nbsp;&nbsp;&nbsp;</td>
                            <td colspan="2" rowspan="2" style="text-align: left; font-size: 8px; vertical-align: top;">
                                <strong>Voyants :</strong><br>
                                {{ !empty($reception->dashboard_warnings) ? implode(', ', (array) $reception->dashboard_warnings) : 'Aucun voyant signalé' }}
                            </td>
                        </tr>
                        <tr>
                            <td><strong>ARG %</strong></td>
                            <td>&nbsp;&nbsp;&nbsp;&nbsp;</td>
                        </tr>
                    </tbody>
                </table>
                <div class="legend-box">
                    <strong>Légende avaries :</strong> &nbsp; <strong>X</strong> Piqûre &nbsp;|&nbsp; <strong>~</strong> Rayure &nbsp;|&nbsp; <strong>O</strong> Bosse &nbsp;|&nbsp; <strong>////</strong> Casse
                </div>
            </td>
        </tr>
    </table>

    <table class="checklist-table">
        <thead>
            <tr>
                <th style="width: 24%;">Intérieur / Coffre</th>
                <th style="width: 9%; text-align: center;">Oui / Non</th>
                <th style="width: 24%;">Documents &amp; Outillage</th>
                <th style="width: 9%; text-align: center;">Oui / Non</th>
                <th style="width: 25%;">Équipements &amp; Extérieur</th>
                <th style="width: 9%; text-align: center;">Oui / Non</th>
            </tr>
        </thead>
        <tbody>
            @for($r = 0; $r < 8; $r++)
                <tr>
                    <td>{{ $col1Items[$r][0] }}</td>
                    <td style="text-align: center;">
                        <span class="chk {{ $col1Items[$r][1] ? 'chk-on' : '' }}">{{ $col1Items[$r][1] ? '✓' : '' }}</span>
                        <span class="chk"></span>
                    </td>
                    <td>{{ $col2Items[$r][0] }}</td>
                    <td style="text-align: center;">
                        <span class="chk {{ $col2Items[$r][1] ? 'chk-on' : '' }}">{{ $col2Items[$r][1] ? '✓' : '' }}</span>
                        <span class="chk"></span>
                    </td>
                    <td>{{ $col3Items[$r][0] }}</td>
                    <td style="text-align: center;">
                        <span class="chk {{ $col3Items[$r][1] ? 'chk-on' : '' }}">{{ $col3Items[$r][1] ? '✓' : '' }}</span>
                        <span class="chk"></span>
                    </td>
                </tr>
            @endfor
        </tbody>
    </table>

    <table class="bottom-table">
        <tr>
            <td style="width: 34%; padding-right: 8px;">
                <div class="fuel-box">
                    <div style="font-weight: bold; margin-bottom: 2px;">Niveau Carburant : {{ $fuelPct }}%</div>
                    <div class="fuel-bar">
                        <div class="fuel-fill" style="width: {{ $fuelPct }}%;"></div>
                    </div>
                    <div style="font-size: 7.8px; color: #334155;">0 &nbsp;&nbsp; 1/4 &nbsp;&nbsp; 1/2 &nbsp;&nbsp; 3/4 &nbsp;&nbsp; F</div>
                </div>
            </td>
            <td style="width: 66%;">
                <table class="visa-table">
                    <thead>
                        <tr>
                            <th>Visa réceptionnaire</th>
                            <th>Visa client ou son préposé pour constat avariés</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>{{ $reception->receiver?->name ?? 'Réceptionniste' }}</td>
                            <td>Lu et approuvé à l'entrée atelier</td>
                        </tr>
                    </tbody>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
