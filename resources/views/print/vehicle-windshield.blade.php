<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Fiche Pare-brise — {{ $product->title }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        @page { size: A4 portrait; margin: 12mm; }
        body { background: #f1f5f9; font-family: 'Segoe UI', system-ui, sans-serif; }
        .sheet { max-width: 794px; margin: 20px auto; background: #fff; border-radius: 16px; overflow: hidden; box-shadow: 0 12px 30px rgba(15,23,42,0.12); border: 2px solid #0f172a; }
        .sheet-header { background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%); color: #fff; padding: 24px 28px; }
        .price-box { background: #ecfdf5; border: 2px solid #10b981; border-radius: 14px; padding: 16px 22px; }
        .spec-card { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px 14px; }
        @media print {
            body { background: #fff !important; }
            .no-print { display: none !important; }
            .sheet { margin: 0; max-width: 100%; box-shadow: none; border-radius: 0; }
        }
    </style>
</head>
<body>
    <div class="no-print text-center py-3 bg-dark text-white d-flex justify-content-center align-items-center gap-3">
        <span class="small">Fiche pare-brise A4 prête à imprimer</span>
        <button type="button" class="btn btn-success btn-sm fw-semibold" onclick="window.print()">
            <i class="bi bi-printer-fill me-1"></i>Imprimer / Enregistrer en PDF
        </button>
        <button type="button" class="btn btn-outline-light btn-sm" onclick="window.close()">Fermer</button>
    </div>

    @php
        $specs = is_array($product->vehicle_specs) ? $product->vehicle_specs : [];
    @endphp

    <div class="sheet">
        <div class="sheet-header d-flex justify-content-between align-items-center gap-3">
            <div>
                <div class="badge bg-success mb-2 px-3 py-2 fs-6">À VENDRE · {{ strtoupper($product->condition ?: 'OCCASION') }}</div>
                <h1 class="h2 fw-bold mb-1">{{ $product->title }}</h1>
                <div class="text-white-50">{{ $tenant->name }}{{ $tenant->city ? ' — '.$tenant->city : '' }}</div>
            </div>
            <div class="text-end">
                <div class="fw-bold fs-4 text-warning">MboaCar</div>
                <div class="small text-white-50">mboacar.com</div>
            </div>
        </div>

        <div class="p-4">
            <div class="price-box d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
                <div>
                    <div class="text-uppercase small fw-bold text-success">Prix de vente</div>
                    <div class="display-5 fw-bold text-dark mb-0">{{ number_format((int) $product->price, 0, ',', ' ') }} <span class="fs-4">FCFA</span></div>
                </div>
                <div class="d-flex flex-column align-items-end gap-1">
                    @if(!empty($specs['negotiable']))
                        <span class="badge bg-success fs-6 px-3 py-2"><i class="bi bi-tag-fill me-1"></i>Prix négociable</span>
                    @endif
                    @if(!empty($specs['papers_ok']))
                        <span class="badge bg-primary fs-6 px-3 py-2"><i class="bi bi-file-earmark-check-fill me-1"></i>Papiers en règle</span>
                    @endif
                </div>
            </div>

            <div class="row g-3 mb-4">
                <div class="col-4">
                    <div class="spec-card">
                        <div class="small text-muted">Année</div>
                        <div class="fs-5 fw-bold text-dark">{{ $specs['year'] ?? $product->vehicle_year_from ?? '—' }}</div>
                    </div>
                </div>
                <div class="col-4">
                    <div class="spec-card">
                        <div class="small text-muted">Kilométrage</div>
                        <div class="fs-5 fw-bold text-dark">{{ isset($specs['mileage']) && $specs['mileage'] !== '' ? number_format((int) $specs['mileage'], 0, ',', ' ').' km' : '—' }}</div>
                    </div>
                </div>
                <div class="col-4">
                    <div class="spec-card">
                        <div class="small text-muted">Boîte</div>
                        <div class="fs-5 fw-bold text-dark text-capitalize">{{ $specs['transmission'] ?? '—' }}</div>
                    </div>
                </div>
                <div class="col-4">
                    <div class="spec-card">
                        <div class="small text-muted">Carburant</div>
                        <div class="fs-5 fw-bold text-dark text-capitalize">{{ $specs['fuel'] ?? '—' }}</div>
                    </div>
                </div>
                <div class="col-4">
                    <div class="spec-card">
                        <div class="small text-muted">Couleur / Portes</div>
                        <div class="fs-5 fw-bold text-dark">{{ trim(($specs['color'] ?? '—').(!empty($specs['doors']) ? ' · '.$specs['doors'].' p.' : '')) }}</div>
                    </div>
                </div>
                <div class="col-4">
                    <div class="spec-card">
                        <div class="small text-muted">Ville</div>
                        <div class="fs-5 fw-bold text-dark">{{ $specs['city'] ?? $tenant->city ?? '—' }}</div>
                    </div>
                </div>
            </div>

            @if($product->description)
                <div class="mb-4">
                    <div class="small fw-bold text-uppercase text-muted mb-1">Description</div>
                    <p class="mb-0 text-dark">{{ \Illuminate\Support\Str::limit($product->description, 360) }}</p>
                </div>
            @endif

            <div class="row g-3 align-items-center border-top pt-4">
                <div class="col-7">
                    <div class="fw-bold fs-5 text-dark mb-1">Intéressé(e) par ce véhicule ?</div>
                    <p class="text-muted small mb-2">
                        Scannez le QR Code avec votre téléphone pour voir toutes les photos, contacter le vendeur sur WhatsApp ou réserver un essai.
                    </p>
                    <div class="fs-5 fw-bold text-primary">
                        <i class="bi bi-telephone-fill me-1"></i>{{ $tenant->phone ?: 'Voir sur MboaCar' }}
                    </div>
                    <div class="small text-muted mt-1">{{ $tenant->name }}{{ $tenant->address ? ' · '.$tenant->address : '' }}</div>
                    @if(!empty($specs['vin']))
                        <div class="small text-success fw-semibold mt-2">
                            <i class="bi bi-shield-check me-1"></i>Historique vérifiable MboaCar Check (VIN : {{ $specs['vin'] }})
                        </div>
                    @endif
                </div>
                <div class="col-5 text-center">
                    <div class="p-2 border rounded-4 d-inline-block bg-white">
                        <img
                            src="https://api.qrserver.com/v1/create-qr-code/?size=220x220&data={{ urlencode($publicUrl) }}"
                            alt="QR Code annonce {{ $product->title }}"
                            width="200"
                            height="200"
                        />
                    </div>
                    <div class="small fw-semibold text-muted mt-1">Scanner pour voir l'annonce</div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
