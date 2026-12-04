<?php

namespace App\Services;

use App\Models\Tenant;

/**
 * Catalogue centralisé de tous les éléments de la barre latérale pro (sidebar).
 * Sert de source de vérité pour :
 * - les cases à cocher dans /professionnels (création & modification),
 * - le filtrage de la sidebar dans TenantLayout.vue,
 * - la synchronisation des permissions Spatie,
 * - le blocage serveur 403 dans EnsureTenantUser.
 */
class TenantMenuCatalog
{
    /**
     * Définition complète des menus pro (hors Abonnement réservé au propriétaire).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function allItems(): array
    {
        return [
            // 1. Général
            [
                'key' => 'dashboard',
                'label' => 'Tableau de bord',
                'icon' => 'bi-speedometer2',
                'group' => 'Général',
                'prefixes' => ['tableau-de-bord'],
                'permissions' => [],
                'types' => null,
            ],
            [
                'key' => 'ai_assistant',
                'label' => 'Assistant IA Diagnostic',
                'icon' => 'bi-stars',
                'group' => 'Général',
                'prefixes' => ['assistant-ia'],
                'permissions' => ['diagnostics.manage'],
                'types' => [Tenant::TYPE_GARAGE, Tenant::TYPE_TECHNICAL_CENTER, Tenant::TYPE_INSURANCE],
            ],
            [
                'key' => 'messaging',
                'label' => 'Messagerie & Support',
                'icon' => 'bi-chat-dots',
                'group' => 'Général',
                'prefixes' => ['messagerie'],
                'permissions' => [],
                'types' => null,
            ],
            [
                'key' => 'b2b_network',
                'label' => 'Réseau B2B & Entraide',
                'icon' => 'bi-diagram-3',
                'group' => 'Général',
                'prefixes' => ['reseau-b2b'],
                'permissions' => [],
                'types' => null,
            ],

            // 2. Clients & Opérations Atelier
            [
                'key' => 'clients',
                'label' => 'Clients / Assurés',
                'icon' => 'bi-people',
                'group' => 'Clients & Atelier',
                'prefixes' => ['clients'],
                'permissions' => ['clients.view', 'clients.manage'],
                'types' => null,
            ],
            [
                'key' => 'vehicles',
                'label' => 'Véhicules',
                'icon' => 'bi-car-front',
                'group' => 'Clients & Atelier',
                'prefixes' => ['vehicules'],
                'permissions' => ['vehicles.view', 'vehicles.manage', 'clients.view'],
                'types' => [Tenant::TYPE_GARAGE, Tenant::TYPE_TECHNICAL_CENTER, Tenant::TYPE_INSURANCE],
            ],
            [
                'key' => 'fleets',
                'label' => 'Flottes Entreprises',
                'icon' => 'bi-buildings',
                'group' => 'Clients & Atelier',
                'prefixes' => ['flottes'],
                'permissions' => ['clients.view', 'clients.manage'],
                'types' => [Tenant::TYPE_GARAGE, Tenant::TYPE_INSURANCE],
            ],
            [
                'key' => 'appointments',
                'label' => 'Rendez-vous',
                'icon' => 'bi-calendar-check',
                'group' => 'Clients & Atelier',
                'prefixes' => ['rendez-vous'],
                'permissions' => ['appointments.view', 'appointments.manage'],
                'types' => [Tenant::TYPE_GARAGE, Tenant::TYPE_TECHNICAL_CENTER, Tenant::TYPE_INSURANCE],
            ],
            [
                'key' => 'planning',
                'label' => 'Planning Atelier / Lignes',
                'icon' => 'bi-calendar3',
                'group' => 'Clients & Atelier',
                'prefixes' => ['planning-atelier'],
                'permissions' => ['planning.manage', 'appointments.view', 'repair_orders.view'],
                'types' => [Tenant::TYPE_GARAGE, Tenant::TYPE_TECHNICAL_CENTER],
            ],
            [
                'key' => 'maintenance_reminders',
                'label' => 'Rappels d\'entretien',
                'icon' => 'bi-bell',
                'group' => 'Clients & Atelier',
                'prefixes' => ['rappels-entretien'],
                'permissions' => ['clients.view', 'clients.manage'],
                'types' => [Tenant::TYPE_GARAGE, Tenant::TYPE_TECHNICAL_CENTER, Tenant::TYPE_INSURANCE],
            ],
            [
                'key' => 'receptions',
                'label' => 'Réceptions & Courtoisie',
                'icon' => 'bi-clipboard-check',
                'group' => 'Clients & Atelier',
                'prefixes' => ['receptions'],
                'permissions' => ['receptions.manage'],
                'types' => [Tenant::TYPE_GARAGE],
            ],
            [
                'key' => 'inspections',
                'label' => 'Inspections Visuelles (DVI)',
                'icon' => 'bi-camera',
                'group' => 'Clients & Atelier',
                'prefixes' => ['inspections'],
                'permissions' => ['diagnostics.manage', 'repair_orders.view'],
                'types' => [Tenant::TYPE_GARAGE],
            ],
            [
                'key' => 'technical_inspection',
                'label' => 'Visite Technique (PV)',
                'icon' => 'bi-clipboard2-check',
                'group' => 'Clients & Atelier',
                'prefixes' => ['visite-technique'],
                'permissions' => ['clients.view', 'repair_orders.view', 'diagnostics.manage'],
                'types' => [Tenant::TYPE_TECHNICAL_CENTER],
            ],
            [
                'key' => 'insurance',
                'label' => 'Assurances & Sinistres',
                'icon' => 'bi-shield-check',
                'group' => 'Clients & Atelier',
                'prefixes' => ['assurances'],
                'permissions' => ['clients.view', 'invoices.view', 'repair_orders.view'],
                'types' => [Tenant::TYPE_GARAGE, Tenant::TYPE_INSURANCE],
            ],
            [
                'key' => 'repair_orders',
                'label' => 'Ordres de réparation (OR)',
                'icon' => 'bi-wrench-adjustable',
                'group' => 'Clients & Atelier',
                'prefixes' => ['ordres-reparation'],
                'permissions' => ['repair_orders.view', 'repair_orders.manage', 'quality_control.manage', 'vehicle_exit.manage'],
                'types' => [Tenant::TYPE_GARAGE],
            ],
            [
                'key' => 'subcontracting',
                'label' => 'Sous-traitance',
                'icon' => 'bi-truck-front',
                'group' => 'Clients & Atelier',
                'prefixes' => ['sous-traitance'],
                'permissions' => ['repair_orders.view', 'repair_orders.manage'],
                'types' => [Tenant::TYPE_GARAGE],
            ],
            [
                'key' => 'quotes',
                'label' => 'Devis',
                'icon' => 'bi-file-earmark-text',
                'group' => 'Clients & Atelier',
                'prefixes' => ['devis'],
                'permissions' => ['quotes.view', 'quotes.manage'],
                'types' => [Tenant::TYPE_GARAGE],
            ],
            [
                'key' => 'workshop',
                'label' => 'Atelier (Mes OR)',
                'icon' => 'bi-tools',
                'group' => 'Clients & Atelier',
                'prefixes' => ['atelier'],
                'permissions' => ['repair_orders.view_own', 'diagnostics.manage'],
                'types' => [Tenant::TYPE_GARAGE],
            ],

            // 3. Stock & Finances
            [
                'key' => 'inventory',
                'label' => 'Stock & Pièces',
                'icon' => 'bi-box-seam',
                'group' => 'Stock & Finances',
                'prefixes' => ['stock'],
                'permissions' => ['stock.view', 'stock.manage', 'stock.transfer'],
                'types' => [Tenant::TYPE_GARAGE],
            ],
            [
                'key' => 'tools_bulk',
                'label' => 'Outillage & Vrac',
                'icon' => 'bi-droplet-half',
                'group' => 'Stock & Finances',
                'prefixes' => ['outillage-vrac'],
                'permissions' => ['stock.view', 'stock.manage'],
                'types' => [Tenant::TYPE_GARAGE],
            ],
            [
                'key' => 'purchasing',
                'label' => 'Approvisionnement & Fournisseurs',
                'icon' => 'bi-truck',
                'group' => 'Stock & Finances',
                'prefixes' => ['approvisionnement', 'fournisseurs'],
                'permissions' => ['purchase_orders.manage', 'suppliers.manage'],
                'types' => [Tenant::TYPE_GARAGE],
            ],
            [
                'key' => 'invoices',
                'label' => 'Factures, Paiements & Caisse',
                'icon' => 'bi-receipt',
                'group' => 'Stock & Finances',
                'prefixes' => ['factures', 'paiements', 'caisse'],
                'permissions' => ['invoices.view', 'invoices.manage', 'payments.manage', 'cash_register.manage'],
                'types' => null,
            ],
            [
                'key' => 'accounting',
                'label' => 'Comptabilité (SYSCOHADA)',
                'icon' => 'bi-journal-bookmark',
                'group' => 'Stock & Finances',
                'prefixes' => ['comptabilite'],
                'permissions' => ['accounting.view', 'accounting.manage'],
                'types' => null,
            ],
            [
                'key' => 'reports',
                'label' => 'Rapports & Statistiques',
                'icon' => 'bi-graph-up',
                'group' => 'Stock & Finances',
                'prefixes' => ['rapports'],
                'permissions' => ['reports.view'],
                'types' => null,
            ],

            // 4. Marketplace, Vitrine & SOS
            [
                'key' => 'marketplace_products',
                'label' => 'Marketplace — Pièces & Voitures',
                'icon' => 'bi-box2-heart',
                'group' => 'Marketplace & Vitrine',
                'prefixes' => ['marketplace-gestion/produits'],
                'permissions' => ['stock.manage'],
                'types' => null,
            ],
            [
                'key' => 'marketplace_orders',
                'label' => 'Marketplace — Commandes reçues',
                'icon' => 'bi-bag-check',
                'group' => 'Marketplace & Vitrine',
                'prefixes' => ['marketplace-gestion/commandes'],
                'permissions' => ['stock.manage'],
                'types' => null,
            ],
            [
                'key' => 'showcase',
                'label' => 'Ma Vitrine & Prestations',
                'icon' => 'bi-shop-window',
                'group' => 'Marketplace & Vitrine',
                'prefixes' => ['vitrine-prestations'],
                'permissions' => ['settings.manage'],
                'types' => null,
            ],
            [
                'key' => 'sos',
                'label' => 'SOS Dépannage',
                'icon' => 'bi-geo-alt-fill',
                'group' => 'Marketplace & Vitrine',
                'prefixes' => ['depannage-sos'],
                'permissions' => ['receptions.manage', 'appointments.manage'],
                'types' => [Tenant::TYPE_GARAGE],
            ],
            [
                'key' => 'after_sales',
                'label' => 'Après-vente & Fidélité',
                'icon' => 'bi-award',
                'group' => 'Marketplace & Vitrine',
                'prefixes' => ['apres-vente'],
                'permissions' => ['after_sales.manage'],
                'types' => [Tenant::TYPE_GARAGE, Tenant::TYPE_TECHNICAL_CENTER, Tenant::TYPE_INSURANCE],
            ],

            // 5. Administration
            [
                'key' => 'agencies',
                'label' => 'Agences',
                'icon' => 'bi-building',
                'group' => 'Administration',
                'prefixes' => ['agences'],
                'permissions' => ['agencies.view', 'agencies.manage'],
                'types' => [Tenant::TYPE_GARAGE, Tenant::TYPE_TECHNICAL_CENTER, Tenant::TYPE_INSURANCE],
            ],
            [
                'key' => 'professionals',
                'label' => 'Professionnels & Équipe',
                'icon' => 'bi-person-plus',
                'group' => 'Administration',
                'prefixes' => ['professionnels'],
                'permissions' => ['users.view', 'users.manage'],
                'types' => null,
            ],
            [
                'key' => 'hr',
                'label' => 'RH, Pointage & Paie',
                'icon' => 'bi-person-badge',
                'group' => 'Administration',
                'prefixes' => ['rh'],
                'permissions' => ['hr.manage'],
                'types' => [Tenant::TYPE_GARAGE, Tenant::TYPE_TECHNICAL_CENTER, Tenant::TYPE_INSURANCE],
            ],
            [
                'key' => 'settings',
                'label' => 'Paramètres Espace',
                'icon' => 'bi-gear',
                'group' => 'Administration',
                'prefixes' => ['parametres-espace'],
                'permissions' => ['settings.manage'],
                'types' => null,
            ],
            [
                'key' => 'affiliation',
                'label' => 'Affiliation & Parrainage',
                'icon' => 'bi-ticket-perforated',
                'group' => 'Administration',
                'prefixes' => ['affiliation'],
                'permissions' => ['settings.manage', 'payments.manage'],
                'types' => null,
            ],
        ];
    }

    /**
     * Retourne les menus applicables au type d'établissement, regroupés par catégorie.
     *
     * @return array<int, array{group: string, items: array<int, array{key: string, label: string, icon: string}>}>
     */
    public static function groupedForTenantType(string $tenantType): array
    {
        $groups = [];
        foreach (self::allItems() as $item) {
            if ($item['types'] !== null && ! in_array($tenantType, $item['types'], true)) {
                continue;
            }
            $g = $item['group'];
            if (! isset($groups[$g])) {
                $groups[$g] = ['group' => $g, 'items' => []];
            }
            $groups[$g]['items'][] = [
                'key' => $item['key'],
                'label' => $item['label'],
                'icon' => $item['icon'],
            ];
        }

        return array_values($groups);
    }

    /**
     * Liste plate de toutes les clés de menus valides.
     *
     * @return array<int, string>
     */
    public static function allKeys(): array
    {
        return array_map(fn (array $i) => $i['key'], self::allItems());
    }

    /**
     * Pré-remplissage par défaut des menus selon le rôle métier choisi.
     *
     * @return array<string, array<int, string>>
     */
    public static function defaultMenusByRole(string $tenantType): array
    {
        $availableKeys = [];
        foreach (self::allItems() as $item) {
            if ($item['types'] === null || in_array($tenantType, $item['types'], true)) {
                $availableKeys[] = $item['key'];
            }
        }

        $presets = [
            'gerant' => $availableKeys,
            'receptionniste' => [
                'dashboard', 'messaging', 'clients', 'vehicles', 'fleets',
                'appointments', 'planning', 'maintenance_reminders', 'receptions',
                'quotes', 'invoices', 'sos', 'after_sales',
            ],
            'chef_atelier' => [
                'dashboard', 'ai_assistant', 'messaging', 'clients', 'vehicles',
                'appointments', 'planning', 'receptions', 'inspections', 'technical_inspection',
                'repair_orders', 'subcontracting', 'quotes', 'workshop', 'inventory', 'sos',
            ],
            'mecanicien' => [
                'dashboard', 'ai_assistant', 'messaging', 'vehicles', 'inspections', 'workshop', 'inventory',
            ],
            'magasinier' => [
                'dashboard', 'messaging', 'inventory', 'tools_bulk', 'purchasing',
                'marketplace_products', 'marketplace_orders',
            ],
            'comptable' => [
                'dashboard', 'messaging', 'clients', 'quotes', 'invoices', 'accounting', 'reports',
            ],
        ];

        $result = [];
        foreach ($presets as $role => $keys) {
            $result[$role] = array_values(array_intersect($keys, $availableKeys));
        }

        return $result;
    }

    /**
     * Calcule toutes les permissions Spatie nécessaires pour les menus cochés.
     *
     * @param  array<int, string>  $menuKeys
     * @return array<int, string>
     */
    public static function permissionsForMenus(array $menuKeys): array
    {
        $byKey = [];
        foreach (self::allItems() as $item) {
            $byKey[$item['key']] = $item['permissions'];
        }

        $perms = [];
        foreach ($menuKeys as $key) {
            foreach ($byKey[$key] ?? [] as $p) {
                $perms[$p] = true;
            }
        }

        return array_keys($perms);
    }

    /**
     * Associe un chemin URL entrant à la clé de menu correspondante (pour le blocage serveur 403).
     * Retourne null pour les routes neutres (profil, déconnexion, tutoriel, live badges, etc.).
     */
    public static function resolveMenuKeyForPath(string $path): ?string
    {
        $clean = ltrim(strtolower(trim($path)), '/');

        // Routes toujours accessibles à tout utilisateur authentifié
        foreach (['mon-profil', 'deconnexion', 'tutoriel', 'api/tenant/live-badges', 'offline', 'mon-poste'] as $neutral) {
            if ($clean === $neutral || str_starts_with($clean, $neutral.'/')) {
                return null;
            }
        }

        // Trie les préfixes du plus long au plus court pour éviter les collisions (ex: marketplace-gestion/produits)
        $matches = [];
        foreach (self::allItems() as $item) {
            foreach ($item['prefixes'] as $prefix) {
                $matches[] = ['prefix' => $prefix, 'key' => $item['key']];
            }
        }
        usort($matches, fn ($a, $b) => strlen($b['prefix']) <=> strlen($a['prefix']));

        foreach ($matches as $m) {
            $p = $m['prefix'];
            if ($clean === $p || str_starts_with($clean, $p.'/')) {
                return $m['key'];
            }
        }

        return null;
    }
}
