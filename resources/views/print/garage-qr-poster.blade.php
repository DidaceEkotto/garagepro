<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Affiche QR Code — {{ $tenant->name }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        @page { size: A4 portrait; margin: 12mm; }
        body { background: #f1f5f9; font-family: 'Segoe UI', system-ui, sans-serif; }
        .poster { max-width: 760px; margin: 20px auto; background: #fff; border-radius: 20px; overflow: hidden; box-shadow: 0 14px 36px rgba(15,23,42,0.14); border: 3px solid #0f172a; }
        .poster-top { background: linear-gradient(135deg, #0f172a 0%, #1d4ed8 100%); color: #fff; padding: 34px 28px; text-align: center; }
        @media print {
            body { background: #fff !important; }
            .no-print { display: none !important; }
            .poster { margin: 0; max-width: 100%; box-shadow: none; border-radius: 0; }
        }
    </style>
</head>
<body>
    <div class="no-print text-center py-3 bg-dark text-white d-flex justify-content-center align-items-center gap-3">
        <span class="small">Affiche comptoir A4 prête à imprimer et coller dans votre établissement</span>
        <button type="button" class="btn btn-success btn-sm fw-semibold" onclick="window.print()">
            <i class="bi bi-printer-fill me-1"></i>Imprimer / Enregistrer en PDF
        </button>
        <button type="button" class="btn btn-outline-light btn-sm" onclick="window.close()">Fermer</button>
    </div>

    <div class="poster">
        <div class="poster-top">
            <div class="badge bg-warning text-dark px-3 py-2 mb-3 fw-bold fs-6">
                <i class="bi bi-qr-code-scan me-1"></i>SCANNEZ AVEC VOTRE TÉLÉPHONE
            </div>
            <h1 class="display-5 fw-bold mb-2">{{ $tenant->name }}</h1>
            <div class="fs-5 text-white-50">
                {{ $tenant->formatted_location ?: trim(($tenant->address ? $tenant->address.', ' : '').($tenant->city ?? '')) }}
            </div>
        </div>

        <div class="p-4 p-md-5 text-center">
            <div class="p-3 border border-2 border-dark rounded-4 d-inline-block bg-white shadow-sm mb-4">
                <img
                    src="https://api.qrserver.com/v1/create-qr-code/?size=300x300&data={{ urlencode($publicUrl) }}"
                    alt="QR Code vitrine {{ $tenant->name }}"
                    width="280"
                    height="280"
                />
            </div>

            <h2 class="h4 fw-bold text-dark mb-3">Prenez rendez-vous en ligne en 30 secondes</h2>

            <div class="row g-3 text-start mb-4">
                <div class="col-6">
                    <div class="p-3 rounded-3 bg-light border h-100">
                        <i class="bi bi-calendar-check-fill text-primary fs-4 d-block mb-1"></i>
                        <div class="fw-bold">Rendez-vous sans attente</div>
                        <div class="small text-muted">Choisissez vos prestations et votre créneau.</div>
                    </div>
                </div>
                <div class="col-6">
                    <div class="p-3 rounded-3 bg-light border h-100">
                        <i class="bi bi-shop text-success fs-4 d-block mb-1"></i>
                        <div class="fw-bold">Pièces &amp; Voitures en vente</div>
                        <div class="small text-muted">Consultez notre catalogue disponible.</div>
                    </div>
                </div>
                <div class="col-6">
                    <div class="p-3 rounded-3 bg-light border h-100">
                        <i class="bi bi-star-fill text-warning fs-4 d-block mb-1"></i>
                        <div class="fw-bold">Avis clients vérifiés</div>
                        <div class="small text-muted">Partagez votre satisfaction en 1 clic.</div>
                    </div>
                </div>
                <div class="col-6">
                    <div class="p-3 rounded-3 bg-light border h-100">
                        <i class="bi bi-telephone-fill text-dark fs-4 d-block mb-1"></i>
                        <div class="fw-bold">Contact direct</div>
                        <div class="small text-muted">{{ $tenant->phone ?: 'Voir sur notre vitrine' }}</div>
                    </div>
                </div>
            </div>

            <div class="pt-3 border-top d-flex justify-content-between align-items-center small text-muted">
                <span><strong>{{ $publicUrl }}</strong></span>
                <span>Propulsé par <strong class="text-dark">MboaCar</strong></span>
            </div>
        </div>
    </div>
</body>
</html>
