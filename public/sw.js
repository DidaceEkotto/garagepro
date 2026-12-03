const CACHE_VERSION = 'mboacar-pwa-v4';
const STATIC_CACHE = `${CACHE_VERSION}-static`;
const PAGE_CACHE = `${CACHE_VERSION}-pages`;
const INERTIA_CACHE = `${CACHE_VERSION}-inertia`;
const APP_SHELL_KEY = `${self.location.origin}/__mboacar_app_shell__`;

const NO_CACHE_PREFIXES = [
    '/admin',
    '/mon-espace-client',
    '/devis-public/',
    '/suivi/',
    '/carnet/',
    '/pv-visite/',
    '/connexion',
    '/deconnexion',
    '/offline/',
    '/assistant-ia',
    '/paiements',
];

const CACHEABLE_CDN_HOSTS = [
    'cdn.jsdelivr.net',
    'fonts.googleapis.com',
    'fonts.gstatic.com',
];

function isSensitiveNoCachePath(pathname) {
    return NO_CACHE_PREFIXES.some((p) => pathname === p || pathname.startsWith(p));
}

function escapeHtmlAttr(str) {
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/"/g, '&quot;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');
}

function buildHtmlFromShellAndInertia(shellHtml, inertiaJsonText) {
    const escaped = escapeHtmlAttr(inertiaJsonText);
    if (/data-page="[^"]*"/.test(shellHtml)) {
        return shellHtml.replace(/data-page="[^"]*"/, `data-page="${escaped}"`);
    }
    return shellHtml;
}

self.addEventListener('message', (event) => {
    const data = event.data;
    if (!data || typeof data !== 'object') return;

    if (data.type === 'CLEAR_AUTH_CACHES') {
        event.waitUntil(
            Promise.all([
                caches.delete(PAGE_CACHE).catch(() => {}),
                caches.delete(INERTIA_CACHE).catch(() => {}),
            ])
        );
        return;
    }

    if (data.type === 'CACHE_INERTIA_PAGE' && data.url && data.page) {
        event.waitUntil((async () => {
            try {
                const targetUrl = new URL(data.url, self.location.origin);
                if (targetUrl.origin !== self.location.origin || isSensitiveNoCachePath(targetUrl.pathname)) {
                    return;
                }
                const cache = await caches.open(INERTIA_CACHE);
                const payload = JSON.stringify(data.page);
                const makeRes = () => new Response(payload, {
                    status: 200,
                    headers: {
                        'Content-Type': 'application/json; charset=utf-8',
                        'X-Inertia': 'true',
                        'Vary': 'X-Inertia',
                    },
                });
                const exactKey = `${targetUrl.origin}${targetUrl.pathname}${targetUrl.search}`;
                await cache.put(exactKey, makeRes());
                if (targetUrl.search) {
                    const baseKey = `${targetUrl.origin}${targetUrl.pathname}`;
                    const existingBase = await cache.match(baseKey);
                    if (!existingBase) {
                        await cache.put(baseKey, makeRes());
                    }
                }
            } catch {
                // Non bloquant
            }
        })());
        return;
    }

    if (data.type === 'PRECACHE_ASSETS' && Array.isArray(data.urls)) {
        event.waitUntil((async () => {
            try {
                const cache = await caches.open(STATIC_CACHE);
                const urls = data.urls.filter((u) => typeof u === 'string' && u.startsWith('/'));
                const batchSize = 4;
                for (let i = 0; i < urls.length; i += batchSize) {
                    const batch = urls.slice(i, i + batchSize);
                    await Promise.all(
                        batch.map(async (u) => {
                            try {
                                const abs = new URL(u, self.location.origin).href;
                                const existing = await cache.match(abs);
                                if (existing) return;
                                const res = await fetch(abs, { credentials: 'same-origin' });
                                if (res && res.status === 200) {
                                    await cache.put(abs, res.clone());
                                }
                            } catch {
                                // Ignorer un asset individuel en erreur
                            }
                        })
                    );
                }
            } catch {
                // Non bloquant
            }
        })());
    }
});

const PRECACHE_URLS = [
    '/manifest.webmanifest',
    '/assets/images/logo.png',
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(STATIC_CACHE)
            .then((cache) => cache.addAll(PRECACHE_URLS).catch(() => {}))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) =>
                Promise.all(
                    keys
                        .filter((k) => !k.startsWith(CACHE_VERSION))
                        .map((k) => caches.delete(k))
                )
            )
            .then(() => self.clients.claim())
    );
});

function isStaticAsset(url) {
    return (
        url.pathname.startsWith('/build/') ||
        url.pathname.startsWith('/assets/') ||
        /\.(?:css|js|woff2?|ttf|png|jpg|jpeg|webp|svg|ico)$/i.test(url.pathname)
    );
}

self.addEventListener('fetch', (event) => {
    const req = event.request;

    // Ne jamais intercepter les requêtes d'écriture
    if (req.method !== 'GET') {
        return;
    }

    const url = new URL(req.url);

    // 0. Polices & icônes CDN (Bootstrap Icons, Google Fonts, Select2 CSS) : Cache First
    if (url.origin !== self.location.origin) {
        if (CACHEABLE_CDN_HOSTS.includes(url.hostname)) {
            event.respondWith(
                caches.open(STATIC_CACHE).then(async (cache) => {
                    const cached = await cache.match(req);
                    if (cached) {
                        fetch(req)
                            .then((res) => {
                                if (res && (res.status === 200 || res.type === 'opaque')) {
                                    cache.put(req, res.clone()).catch(() => {});
                                }
                            })
                            .catch(() => {});
                        return cached;
                    }
                    try {
                        const res = await fetch(req);
                        if (res && (res.status === 200 || res.type === 'opaque')) {
                            cache.put(req, res.clone()).catch(() => {});
                        }
                        return res;
                    } catch {
                        return new Response('', { status: 504 });
                    }
                })
            );
        }
        return;
    }

    if (isSensitiveNoCachePath(url.pathname)) {
        return;
    }

    // 1. Assets statiques (Vite /build, images, polices) : Cache First + refresh en arrière-plan
    if (isStaticAsset(url)) {
        event.respondWith(
            caches.open(STATIC_CACHE).then(async (cache) => {
                const cached = await cache.match(req);
                const fetchPromise = fetch(req)
                    .then((res) => {
                        if (res && res.status === 200) {
                            cache.put(req, res.clone()).catch(() => {});
                        }
                        return res;
                    })
                    .catch(() => cached);

                return cached || fetchPromise;
            })
        );
        return;
    }

    // 2. Requêtes GET Inertia (SPA) : Network First avec cache dédié INERTIA_CACHE
    const isInertia = req.headers.get('X-Inertia') === 'true';
    const isPartialInertia = Boolean(req.headers.get('X-Inertia-Partial-Data'));
    const isNavigation = req.mode === 'navigate';

    const exactKey = `${url.origin}${url.pathname}${url.search}`;
    const baseKey = `${url.origin}${url.pathname}`;

    if (isInertia) {
        event.respondWith(
            fetch(req)
                .then((res) => {
                    if (
                        res &&
                        res.status === 200 &&
                        res.headers.get('X-Inertia') === 'true' &&
                        !isPartialInertia
                    ) {
                        const clone = res.clone();
                        caches.open(INERTIA_CACHE).then((cache) => {
                            cache.put(exactKey, clone).catch(() => {});
                        });
                    }
                    return res;
                })
                .catch(async () => {
                    const cache = await caches.open(INERTIA_CACHE);
                    let cached = await cache.match(exactKey);
                    if (!cached && url.search) {
                        cached = await cache.match(baseKey);
                    }
                    if (cached) {
                        return cached;
                    }

                    return new Response(
                        JSON.stringify({ offline: true, path: url.pathname }),
                        {
                            status: 503,
                            headers: {
                                'Content-Type': 'application/json; charset=utf-8',
                                'X-Mboacar-Offline': '1',
                            },
                        }
                    );
                })
        );
        return;
    }

    // 3. Navigations HTML complètes (chargement initial ou F5) : Network First + repli HTML / App Shell + Inertia JSON
    if (isNavigation) {
        event.respondWith(
            fetch(req)
                .then((res) => {
                    const ct = res?.headers?.get('Content-Type') || '';
                    if (res && res.status === 200 && ct.includes('text/html')) {
                        const pageClone = res.clone();
                        const shellClone = res.clone();
                        caches.open(PAGE_CACHE).then((cache) => {
                            cache.put(exactKey, pageClone).catch(() => {});
                            cache.put(APP_SHELL_KEY, shellClone).catch(() => {});
                        });
                    }
                    return res;
                })
                .catch(async () => {
                    const pageCache = await caches.open(PAGE_CACHE);
                    const inertiaCache = await caches.open(INERTIA_CACHE);

                    // A. Si nous avons la donnée Inertia JSON + l'App Shell, on reconstruit la page HTML exacte
                    let cachedInertia = await inertiaCache.match(exactKey);
                    if (!cachedInertia && url.search) {
                        cachedInertia = await inertiaCache.match(baseKey);
                    }
                    const shellRes = await pageCache.match(APP_SHELL_KEY);
                    if (cachedInertia && shellRes) {
                        try {
                            const [shellHtml, inertiaJsonText] = await Promise.all([
                                shellRes.text(),
                                cachedInertia.text(),
                            ]);
                            const rebuiltHtml = buildHtmlFromShellAndInertia(shellHtml, inertiaJsonText);
                            return new Response(rebuiltHtml, {
                                status: 200,
                                headers: { 'Content-Type': 'text/html; charset=utf-8' },
                            });
                        } catch {
                            // Repli ci-dessous
                        }
                    }

                    // B. Sinon, repli sur le HTML déjà mis en cache
                    let cachedHtml = await pageCache.match(exactKey);
                    if (!cachedHtml && url.search) {
                        cachedHtml = await pageCache.match(baseKey);
                    }
                    if (cachedHtml) {
                        return cachedHtml;
                    }

                    // C. Ultime secours si jamais visitée ni pré-cachée
                    return new Response(
                        `<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>MboaCar — Mode Hors Ligne</title><style>body{font-family:system-ui,sans-serif;background:#0f172a;color:#f8fafc;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:20px;text-align:center}.card{max-width:440px;background:#1e293b;border:1px solid rgba(255,255,255,.12);border-radius:18px;padding:28px}h1{font-size:1.3rem;margin:0 0 10px}p{color:#cbd5e1;font-size:.92rem;line-height:1.5}button{margin-top:16px;padding:10px 18px;border:0;border-radius:10px;background:#2563eb;color:#fff;font-weight:700;cursor:pointer;margin-inline:4px}</style></head><body><div class="card"><h1>Mode Hors Ligne</h1><p>Cette page n'a pas encore été enregistrée dans le cache local. Revenez à la page précédente ou réessayez dès que la connexion revient.</p><button onclick="history.back()">Page précédente</button><button onclick="location.reload()">Réessayer</button></div></body></html>`,
                        { status: 200, headers: { 'Content-Type': 'text/html; charset=utf-8' } }
                    );
                })
        );
    }
});
