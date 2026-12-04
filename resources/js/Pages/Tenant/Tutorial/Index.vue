<script setup>
import TenantLayout from '@/Layouts/TenantLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const searchQuery = ref('');
const activeCategory = ref('all');

const categories = [
    { id: 'all', label: 'Tous les modules' },
    { id: 'start', label: 'Démarrage' },
    { id: 'atelier', label: 'Atelier & Clients' },
    { id: 'finance', label: 'Stock & Finance' },
    { id: 'admin', label: 'Administration' },
    { id: 'marketplace', label: 'Marketplace' },
];

const sections = [
    {
        id: 'dashboard',
        category: 'start',
        title: 'Tableau de bord',
        route: '/tableau-de-bord',
        icon: 'bi-speedometer2',
        badge: 'Vue globale',
        summary: 'Pilotez l\'activité quotidienne du garage en un coup d\'œil : chiffre d\'affaires, ordres de réparation en cours, Stock / Inventaire, Balance âgée et liste de démarrage rapide.',
        steps: [
            'Consultez les indicateurs clés en haut de page (OR ouverts, devis en attente, factures du mois, Stock / Inventaire).',
            'Suivez la checklist « Bien démarrer sur MboaCar » (logo, 1er client, 1er OR, affiche QR) pour configurer votre garage en quelques minutes.',
            'Accédez en 1 clic depuis les cartes financières à l\'Extraction CA (par période ou par client) et à la Balance âgée clients.',
        ],
        fields: [
            { name: 'Indicateurs KPI', desc: 'Chiffres calculés en temps réel selon votre agence active.' },
            { name: 'Stock / Inventaire', desc: 'Accès direct à l\'état de votre inventaire et aux pièces sous le seuil minimum.' },
            { name: 'Balance âgée / Impayés', desc: 'Raccourci vers le suivi comptable des factures clients payées et impayées.' },
        ],
        example: 'Le matin à 8h00, le gérant ouvre le Tableau de bord : il vérifie ses OR en cours, consulte l\'état Stock / Inventaire et clique sur Balance âgée pour relancer les factures clients en attente.',
        tip: 'Si vous gérez plusieurs agences, vérifiez en haut de la barre de navigation quelle agence est actuellement active.',
    },
    {
        id: 'ai_assistant',
        category: 'atelier',
        title: 'Assistant IA Diagnostic Auto (MboaCar IA)',
        route: '/assistant-ia',
        icon: 'bi-stars',
        badge: 'Nouveau • IA 100% Auto',
        summary: 'Copilote intelligent strictement spécialisé dans le diagnostic automobile (codes OBD-II, pannes mécaniques/électriques, photos de voyants/pièces et messages vocaux d\'atelier), privé et cloisonné par garage.',
        steps: [
            'Sélectionnez un véhicule en haut du chat pour injecter automatiquement sa fiche et son historique d\'atelier (5 derniers OR et 3 dernières inspections).',
            'Posez une question texte, joignez jusqu\'à 4 photos (voyants, valise OBD, pièces — vidéos interdites) ou enregistrez un message vocal mains libres (enregistré en base de données).',
            'Depuis chaque diagnostic IA, cliquez en 1 clic sur « Créer brouillon Devis », « Ajouter à un OR » ou « Expliquer au client » pour envoyer une version claire et rassurante sur WhatsApp.',
            'Cliquez sur « Oui, résolu » ou « Non » après chaque réponse : les diagnostics validés enrichissent automatiquement la base de connaissances MboaCar pour répondre instantanément aux pannes similaires.',
            'Vous pouvez aussi lancer l\'IA directement depuis n\'importe quel ordre de réparation dans /ordres-reparation via le bouton « IA ».',
        ],
        fields: [
            { name: 'Spécialisation 100 % Auto', desc: 'Refuse automatiquement toute question hors domaine automobile.' },
            { name: 'Confidentialité & Isolation', desc: 'Chaque garage ne voit que ses propres conversations et photos.' },
            { name: 'Référentiel OBD-II & Base vérifiée', desc: 'Les codes OBD fréquents et diagnostics résolus répondent instantanément.' },
        ],
        example: 'Un véhicule arrive avec le code P0300 : le mécanicien ouvre /assistant-ia, sélectionne le véhicule, joint une photo de la valise OBD, obtient les causes et contrôles en 2 secondes puis envoie une explication simple au client sur WhatsApp.',
        tip: 'L\'IA reste une aide au diagnostic : effectuez toujours une vérification physique en atelier avant de commander une pièce.',
    },
    {
        id: 'security_and_media',
        category: 'admin',
        title: 'Carnet QR Multi-Garages, Lightbox Photos & Sécurité Compte',
        route: '/vehicules',
        icon: 'bi-shield-check',
        badge: 'Sécurité & Qualité',
        summary: 'Profitez du carnet numérique public avec QR code agrégeant l\'historique multi-garages, de la visionneuse Lightbox sur toutes vos photos, des rappels devis E-mail/WhatsApp et de la réinitialisation de mot de passe OTP réservée au propriétaire.',
        steps: [
            'Dans /vehicules, ouvrez le Carnet numérique (/carnet/) : toute personne qui scanne le QR code accède à l\'historique complet des réparations du véhicule, même s\'il est passé dans plusieurs garages MboaCar.',
            'Cliquez sur n\'importe quelle photo de l\'espace professionnel (Réceptions, Inspections, Clients, Produits, Profil, Assistant IA) pour l\'ouvrir en plein écran avec navigation Précédent/Suivant, compteur et bouton Télécharger.',
            'Dans /devis, cliquez sur « Rappel » pour relancer le client par E-mail ou WhatsApp (bascule automatique si un seul canal est renseigné).',
            'En cas d\'oubli de mot de passe (/mot-de-passe-oublie), seul le propriétaire principal du compte peut recevoir un code OTP sécurisé par E-mail ou WhatsApp.',
        ],
        fields: [
            { name: 'Alerte pointage RH (/rh)', desc: 'Si aucune fiche de pointage n\'est remplie un jour ouvré, une alerte WhatsApp automatique est envoyée au propriétaire du compte.' },
            { name: 'Édition complète', desc: 'Vous pouvez modifier vos Clients (/clients), Véhicules (/vehicules) et Réceptions (/receptions) à tout moment.' },
        ],
        example: 'Lors de la revente d\'une voiture entretenue chez vous, l\'acheteur scanne l\'étiquette QR du carnet d\'entretien et vérifie immédiatement toutes les interventions certifiées.',
        tip: 'Imprimez ou téléchargez le QR code directement depuis /carnet/ pour le remettre au client.',
    },
    {
        id: 'clients',
        category: 'atelier',
        title: 'Clients',
        route: '/clients',
        icon: 'bi-people',
        badge: 'Base clients',
        summary: 'Enregistrez rapidement vos clients (particuliers ou entreprises) avec l\'essentiel (Nom + WhatsApp) et gardez les informations complémentaires (CNI, sexe, photo) en option.',
        steps: [
            'Cliquez sur « Nouveau client » et saisissez simplement le Nom, le Téléphone WhatsApp et l\'e-mail ou l\'entreprise si besoin.',
            'Dépliez « Informations complémentaires (CNI, sexe, photo, notes — optionnel) » uniquement si vous souhaitez ajouter ces détails.',
            'Relancez un client en 1 clic par WhatsApp ou par e-mail depuis la liste.',
        ],
        fields: [
            { name: 'Téléphone WhatsApp', desc: 'Utilisé pour les relances directes, suivis d\'OR et rappels d\'entretien.' },
            { name: 'Informations complémentaires (optionnel)', desc: 'CNI/Passeport, sexe, photo, profession et notes sont entièrement facultatifs pour accélérer la saisie au comptoir.' },
        ],
        example: 'Au comptoir, vous créez « Jean Dupont » (+237 699 00 11 22) en 10 secondes sans devoir demander sa CNI ou une photo, puis vous lui ajoutez son véhicule.',
        tip: 'Utilisez « Pré-remplir compte MboaCar » pour éviter de ressaisir un client déjà connu sur la plateforme.',
    },
    {
        id: 'customer_portal',
        category: 'atelier',
        title: 'Compte Client Unique (/mon-espace-client)',
        route: '/mon-espace-client',
        icon: 'bi-person-badge',
        badge: 'Multi-garages',
        summary: 'Chaque client possède un compte global unique lié à son numéro WhatsApp sans jamais exposer les données financières ou notes privées d\'un garage à un autre.',
        steps: [
            'Lorsqu\'un client change de garage, cliquez sur « Pré-remplir compte MboaCar » dans Nouveau Client après avoir saisi son WhatsApp ou CNI.',
            'Le client peut se connecter sur /mon-espace-client par code OTP WhatsApp pour consulter ses véhicules, carnets, suivis d\'OR, rendez-vous et factures dans tous ses garages.',
            'S\'il met à jour son profil unique sur /mon-espace-client, son identité est synchronisée avec ses garages.',
        ],
        fields: [
            { name: 'Confidentialité inter-garages', desc: 'Un garage ne voit jamais les factures, prix ou notes d\'un autre garage.' },
        ],
        example: 'Jean Dupont va au Garage A puis au Garage B : au Garage B, son nom, prénom, sexe et CNI se pré-remplissent en 1 clic, et lui retrouve ses deux garages dans /mon-espace-client.',
        tip: 'Communiquez l\'adresse /mon-espace-client à vos clients réguliers pour qu\'ils suivent leurs entretiens en autonomie.',
    },
    {
        id: 'vehicles',
        category: 'atelier',
        title: 'Véhicules',
        route: '/vehicules',
        icon: 'bi-car-front',
        badge: 'Parc auto',
        summary: 'Enregistrez tous les véhicules de l\'atelier avec leur numéro de châssis (VIN) obligatoire, affectez chaque véhicule à son client et accédez à son carnet QR.',
        steps: [
            'Cliquez sur « Nouveau véhicule ».',
            'Sélectionnez le client à qui affecter le véhicule, puis saisissez l\'immatriculation, le N° de châssis (VIN — obligatoire), la marque, le modèle, le kilométrage et la 1ère mise en circulation.',
            'Accédez au Carnet numérique & QR Code ou à l\'historique des réceptions depuis le tableau.',
        ],
        fields: [
            { name: 'Client affecté', desc: 'Relie le véhicule à son propriétaire dans les RDV, réceptions, OR et devis.' },
            { name: 'N° de châssis / VIN (obligatoire)', desc: 'Identifiant unique indispensable pour identifier la voiture sans erreur et commander la bonne référence de pièce.' },
        ],
        example: 'Vous ajoutez une Toyota Corolla (LT 237 AA, VIN JTDBR32E000123456) dans « Véhicules » et l\'affectez au client « Jean Dupont ».',
        tip: 'Vous pouvez aussi mettre à jour le châssis, le kilométrage ou la 1ère mise en circulation directement lors de l\'ouverture d\'un Ordre de Réparation.',
    },
    {
        id: 'appointments',
        category: 'atelier',
        title: 'Rendez-vous (Facultatif)',
        route: '/rendez-vous',
        icon: 'bi-calendar-check',
        badge: 'Planification',
        summary: 'Module entièrement facultatif : planifiez les passages à l\'atelier, générez des liens de réservation sécurisés (24h, usage unique), gérez la file sans rendez-vous, relancez manuellement vos clients et profitez des rappels WhatsApp automatiques 2h et 30min avant (FR, EN, ES, AR, ZH).',
        steps: [
            'Cliquez sur « Nouveau rendez-vous » ou générez un « Lien sécurisé » à partager au client (WhatsApp, Facebook, X, Telegram ou copie directe).',
            'Lorsqu\'un client remplit un lien sécurisé, une alerte apparaît automatiquement dans votre espace : examinez ses informations, cochez « Créer le compte client » et validez le rendez-vous.',
            'Dès validation, le client reçoit automatiquement une confirmation sur WhatsApp et le lien sécurisé devient définitivement inutilisable.',
            'Utilisez le bouton « Relancer » sur n\'importe quel rendez-vous pour envoyer une relance WhatsApp manuelle (standard ou personnalisée).',
            'Les rappels automatiques partent 2h et 30min avant l\'heure prévue sans cron/jobs et sans jamais bloquer l\'application si WhatsApp est hors ligne.',
        ],
        fields: [
            { name: 'Lien sécurisé (24h / Usage unique)', desc: 'Chaque lien est unique, valable 24 heures, ne peut être utilisé que par une seule personne et meurt automatiquement après soumission/confirmation.' },
            { name: 'Création de compte client depuis le lien', desc: 'Convertissez directement les données saisies par le client en fiche Client + Véhicule lors de la validation.' },
            { name: 'Relance manuelle WhatsApp', desc: 'Bouton « Relancer » permettant d\'envoyer un message personnalisé ou le rappel standard.' },
            { name: 'Sans RDV (File) & Filtres', desc: 'Filtrez par Tous, Aujourd\'hui, À venir, File sans RDV ou Terminés, et passez en 1 clic vers Réceptions.' },
        ],
        example: 'Vous générez un lien sécurisé dans « Rendez-vous » et l\'envoyez sur WhatsApp à M. Kamga. Il saisit ses coordonnées, sa plaque et le créneau souhaité. Vous recevez aussitôt une alerte, validez en créant son compte client : il reçoit la confirmation WhatsApp et le lien expire immédiatement.',
        tip: 'Toutes les actions sensibles (annulation, désactivation de lien, suppression, relance) utilisent une modale de confirmation statique sécurisée.',
    },
    {
        id: 'inspections',
        category: 'atelier',
        title: 'Inspections Visuelles (DVI) & Photos',
        route: '/inspections',
        icon: 'bi-camera',
        badge: 'Nouveau',
        summary: 'Réalisez une inspection multi-points rapide (Freins, Pneus, Batterie, Niveaux, Suspension...) avec feux Vert / Orange / Rouge, joignez des photos et envoyez le rapport au client sur WhatsApp.',
        steps: [
            'Cliquez sur « Nouvelle inspection » et sélectionnez le véhicule (et l\'OR si existant).',
            'Cochez chaque point en 1 clic : OK (Vert), À surveiller (Orange) ou Urgent (Rouge) et ajoutez vos photos.',
            'Cliquez sur « Envoyer au client » pour partager le bilan sur WhatsApp et augmenter l\'acceptation des devis.',
        ],
        fields: [
            { name: 'Feux Vert / Orange / Rouge', desc: 'Aide le client à comprendre immédiatement l\'urgence des réparations.' },
            { name: 'Photos avant/après', desc: 'Preuve visuelle jusqu\'à 6 photos par inspection.' },
        ],
        example: 'Vous inspectez une Toyota Hilux : freins en Rouge (Urgent), pneus en Orange. Vous envoyez le résumé WhatsApp avec le lien de suivi en 1 clic.',
        tip: 'Joignez toujours 2 ou 3 photos des pièces usées pour rassurer le client.',
    },
    {
        id: 'planning',
        category: 'atelier',
        title: 'Planning Visuel Atelier (Ponts)',
        route: '/planning-atelier',
        icon: 'bi-calendar3',
        badge: 'Nouveau',
        summary: 'Visualisez la semaine de votre garage par Pont / Baie (Pont 1, Pont 2...) et affectez rapidement un pont ou un mécanicien à chaque rendez-vous et OR actif.',
        steps: [
            'Naviguez d\'une semaine à l\'autre avec « Semaine préc. / Aujourd\'hui / Semaine suiv. ».',
            'Cliquez sur un créneau ou un rendez-vous non affecté pour lui attribuer un pont et un mécanicien.',
            'En bas de page, modifiez directement le mécanicien affecté aux OR en cours.',
        ],
        fields: [
            { name: 'Pont / Baie', desc: 'Évite les embouteillages sur un même poste de travail.' },
        ],
        example: 'Le lundi matin, le chef d\'atelier ouvre « Planning Atelier » et répartit les 5 véhicules du jour sur Pont 1, Pont 2 et Zone Diagnostic.',
        tip: 'Les rendez-vous sans pont attribué apparaissent automatiquement dans un bandeau jaune en haut du planning.',
    },
    {
        id: 'maintenance_reminders',
        category: 'atelier',
        title: 'Rappels Périodiques (Vidange / Visite / Assurance)',
        route: '/rappels-entretien',
        icon: 'bi-bell',
        badge: 'Nouveau',
        summary: 'Fidélisez vos clients automatiquement : suivez les dates d\'échéance (prochaine vidange, visite technique, assurance) et laissez MboaCar relancer sur WhatsApp sous 15 jours.',
        steps: [
            'Cliquez sur « Échéances » sur un véhicule pour définir sa prochaine vidange, visite technique et assurance.',
            'Les pastilles passent automatiquement en Orange (sous 15 jours) ou Rouge (expiré).',
            'MboaCar envoie les rappels WhatsApp automatiquement sans cron/jobs, ou en 1 clic via « Relancer ».',
        ],
        fields: [
            { name: 'Rappel automatique 15j', desc: 'Système non-bloquant avec délai de courtoisie de 14 jours entre deux rappels.' },
        ],
        example: 'La visite technique de la Peugeot 308 expire dans 10 jours : le client reçoit un message WhatsApp de rappel et reprend rendez-vous chez vous.',
        tip: 'Renseignez les dates d\'échéance dès la réception du véhicule pour automatiser vos futurs passages.',
    },
    {
        id: 'fleets',
        category: 'atelier',
        title: 'Flottes Entreprises (B2B) & Facture Groupée',
        route: '/flottes',
        icon: 'bi-buildings',
        badge: 'Nouveau',
        summary: 'Gérez vos comptes entreprises (taxis, sociétés, ONG) : plafond d\'encours, suivi du coût cumulé par véhicule et génération de facture mensuelle groupée en 1 clic.',
        steps: [
            'Cliquez sur « Configurer un compte Flotte » pour définir le plafond d\'encours et le responsable de flotte d\'un client.',
            'Consultez le tableau des véhicules rattachés et le coût total facturé par immatriculation.',
            'En fin de mois, cliquez sur « Facture mensuelle groupée » pour regrouper les OR non facturés en une seule facture.',
        ],
        fields: [
            { name: 'Plafond d\'encours', desc: 'Permet de surveiller l\'impayé total par rapport au crédit autorisé.' },
        ],
        example: 'Une société de livraison a 8 utilitaires chez vous : en fin de mois vous générez 1 facture mensuelle groupée pour tous ses OR.',
        tip: 'Les factures groupées apparaissent automatiquement dans le module Factures.',
    },
    {
        id: 'subcontracting',
        category: 'atelier',
        title: 'Sous-traitance & Dépannage / Remorquage',
        route: '/sous-traitance',
        icon: 'bi-truck-front',
        badge: 'Nouveau',
        summary: 'Suivez les prestations confiées à des partenaires externes (peinture, parallélisme, climatisation...) et vos interventions de dépannage/remorquage avec calcul automatique de marge.',
        steps: [
            'Cliquez sur « Nouvelle intervention » et choisissez le type (Sous-traitance, Dépannage ou Remorquage).',
            'Saisissez le prestataire, le coût d\'achat et le montant refacturé au client : la marge s\'affiche automatiquement.',
            'Mettez à jour le statut (Planifié, En cours, Terminé, Facturé) directement dans le tableau.',
        ],
        fields: [
            { name: 'Marge calculée', desc: 'Différence entre le montant refacturé au client et le coût du prestataire.' },
        ],
        example: 'Vous faites remorquer un véhicule en panne pour 25 000 FCFA et refacturez 35 000 FCFA sur l\'OR : votre marge de 10 000 FCFA est tracée.',
        tip: 'Filtrez par type en haut de page pour isoler rapidement vos remorquages.',
    },
    {
        id: 'tools_bulk',
        category: 'finance',
        title: 'Outillage Atelier & Consommables en Vrac',
        route: '/outillage-vrac',
        icon: 'bi-droplet-half',
        badge: 'Nouveau',
        summary: 'Évitez les pertes d\'outillage (valises diag, clés dynamométriques) grâce au registre Emprunter/Rendre, et suivez vos fûts d\'huile (200 L) ou graisse au litre/kg.',
        steps: [
            'Dans l\'onglet « Registre Outillage », cliquez sur « Emprunter » pour noter quel mécanicien prend un outil, puis « Rendre » au retour.',
            'Dans l\'onglet « Fûts & Consommables Vrac », créez un fût (ex: 200 L) et enregistrez les sorties au litre vers un OR.',
            'Une jauge visuelle passe au rouge dès que le fût atteint le seuil d\'alerte.',
        ],
        fields: [
            { name: 'Jauge de fût', desc: 'Affiche le niveau restant en temps réel selon les entrées et sorties.' },
        ],
        example: 'Un mécanicien sort 4,5 L d\'huile 5W30 depuis le fût de 200 L pour l\'OR-0042 : le niveau passe automatiquement à 195,5 L.',
        tip: 'Associez chaque sortie de vrac à un Ordre de Réparation pour savoir exactement où partent vos consommables.',
    },
    {
        id: 'technical_inspection',
        category: 'atelier',
        title: 'Centre de Contrôle & Visite Technique',
        route: '/visite-technique',
        icon: 'bi-clipboard2-check',
        badge: 'Nouveau',
        summary: 'Établissez des Procès-Verbaux officiels de visite technique (Favorable, Contre-visite, Immobilisation) avec lien QR vérifiable (/pv-visite/{token}) et mise à jour automatique de la date de validité du véhicule.',
        steps: [
            'Cliquez sur « Nouveau PV Visite Technique », choisissez le véhicule, la ligne de contrôle et le verdict.',
            'Évaluez chaque point réglementaire (OK, Mineur, Majeur, Critique).',
            'Partagez le PV officiel par WhatsApp en 1 clic : le client peut consulter son certificat en ligne.',
        ],
        fields: [
            { name: 'PV QR officiel', desc: 'Chaque PV dispose d\'une URL unique sécurisée vérifiable en ligne.' },
        ],
        example: 'Un véhicule passe sur la Ligne 1 et obtient un verdict Favorable : sa date d\'expiration de visite technique (+1 an) est automatiquement mise à jour pour les futurs rappels.',
        tip: 'En cas de contre-visite, les défauts majeurs sont listés automatiquement dans le message WhatsApp envoyé au client.',
    },
    {
        id: 'insurance',
        category: 'finance',
        title: 'Assurances Automobile & Sinistres (Optionnel)',
        route: '/assurances',
        icon: 'bi-shield-check',
        badge: 'Module optionnel',
        summary: 'Module activable ou masquable dans Paramètres Espace : gérez les polices d\'assurance, déclarez les sinistres et enregistrez les accords de prise en charge avec calcul de franchise.',
        steps: [
            'Si votre garage ne traite pas de dossiers d\'assurance, désactivez « Afficher le module Assurances & Sinistres » dans Paramètres Espace pour alléger votre menu.',
            'Dans « Polices d\'assurance », enregistrez le contrat : la date d\'expiration d\'assurance du véhicule est mise à jour automatiquement.',
            'Dans « Dossiers Sinistres », déclarez l\'accident (lié éventuellement à un OR) puis cliquez sur « Accord / Expertise » pour calculer la franchise client.',
        ],
        fields: [
            { name: 'Activation à la carte', desc: 'Masquez ou réactivez ce module à tout moment dans /parametres-espace sans perdre vos données.' },
            { name: 'Calcul de franchise', desc: 'Calcule automatiquement la part assurance et le reste à charge client.' },
        ],
        example: 'Pour un sinistre approuvé à 500 000 FCFA avec 80% assurance, la franchise client de 100 000 FCFA est calculée et envoyée sur WhatsApp.',
        tip: 'Associez le sinistre à un Ordre de Réparation pour suivre facilement les réparations accident.',
    },
    {
        id: 'receptions',
        category: 'atelier',
        title: 'Réceptions',
        route: '/receptions',
        icon: 'bi-clipboard-check',
        badge: 'Entrée véhicule',
        summary: 'Établissez le procès-verbal d\'entrée du véhicule (état des lieux, kilométrage, niveau de carburant, objets laissés, photos et prêt éventuel d\'un véhicule de courtoisie).',
        steps: [
            'Cliquez sur « Nouvelle réception ».',
            'Sélectionnez le Client : son véhicule s\'affiche automatiquement et le « Kilométrage entrée » est pré-rempli avec le dernier kilométrage connu (modifiable si le véhicule a roulé).',
            'Réglez le niveau de carburant, listez les objets laissés dans l\'habitacle (cric, roue de secours, documents) et ajoutez les photos du tour du véhicule.',
            'Si vous prêtez une voiture de remplacement au client, choisissez-la dans « Véhicule de courtoisie » et indiquez la caution.',
        ],
        fields: [
            { name: 'Kilométrage entrée', desc: 'Pré-rempli automatiquement depuis la fiche véhicule lors de la sélection.' },
            { name: 'Véhicule de courtoisie', desc: 'Voiture appartenant au garage prêtée temporairement au client pendant la réparation.' },
            { name: 'Caution (FCFA)', desc: 'Dépôt de garantie demandé au client lorsqu\'un véhicule de courtoisie lui est prêté.' },
        ],
        example: 'M. Boyomo dépose son véhicule LT 237 AA : vous sélectionnez le client, le kilométrage 85 200 km apparaît, vous ajustez le carburant à 50 %, prenez 4 photos des rayures existantes et notez « Cric + carte grise ».',
        tip: 'Les photos prises à la réception protègent le garage en cas de contestation sur une rayure ou un choc lors de la restitution.',
    },
    {
        id: 'repair-orders',
        category: 'atelier',
        title: 'Ordres de réparation (OR)',
        route: '/ordres-reparation',
        icon: 'bi-wrench-adjustable',
        badge: 'Cœur atelier',
        summary: 'Ouvrez le dossier technique des travaux avec une numérotation propre à chaque agence (ex : OR-YDE-2026-00001), les infos véhicule obligatoires, le diagnostic OBD et les tâches mécaniciens.',
        steps: [
            'Cliquez sur « Nouvel OR », choisissez l\'agence (son code agence est automatiquement intégré au numéro de l\'OR), le client, le mécanicien et la priorité.',
            'Vérifiez ou complétez le bloc « Informations véhicule & date d\'ouverture de l\'OR » : N° de châssis (VIN), immatriculation, kilométrage actuel, 1ère mise en circulation et Date de l\'OR (tout est synchronisé sur la fiche véhicule).',
            'Directement dans la même fenêtre, renseignez le « Diagnostic initial (optionnel) » (codes défauts, chrono, notes) et ajoutez vos « Tâches à planifier » (+ Ajouter une tâche) en une seule opération.',
            'Utilisez les boutons « Suivi client » (œil) ou « WhatsApp » sur chaque ligne pour partager le lien de suivi en direct (/suivi/{token}) où le client suit l\'avancement et valide son devis en 1 clic.',
        ],
        fields: [
            { name: 'Numéro d\'OR par agence', desc: 'Chaque agence possède son code (ex : YDE, GAR, DLA) : un OR ouvert à Yaoundé (OR-YDE-2026-00001) se distingue immédiatement d\'un OR de Garoua (OR-GAR-2026-00001).' },
            { name: 'Infos véhicule à l\'ouverture', desc: 'Châssis (VIN), immatriculation, kilométrage, 1ère mise en circulation et date de l\'OR saisis dès l\'ouverture.' },
            { name: 'Codes défauts & Tâches', desc: 'Codes valise OBD (ex : P0300) et découpage des interventions (pont/baie, durée estimée).' },
        ],
        example: 'À l\'agence de Yaoundé (code YDE), vous ouvrez l\'OR-YDE-2026-00001 : le châssis, la plaque, le kilométrage (85 400 km) et la 1ère mise en circulation se pré-remplissent, vous saisissez le code P0300 et planifiez 2 tâches sur le Pont 1.',
        tip: 'Définissez le code court de chaque agence dans le menu Agences pour obtenir une numérotation d\'OR claire et distincte par site.',
    },
    {
        id: 'quotes',
        category: 'atelier',
        title: 'Devis',
        route: '/devis',
        icon: 'bi-file-earmark-text',
        badge: 'Chiffrage',
        summary: 'Établissez des devis détaillés (main-d\'œuvre, pièces neuves ou d\'occasion, consommables, sous-traitance) avec gestion des niveaux d\'urgence et multi-versions.',
        steps: [
            'Cliquez sur « Nouveau devis » et sélectionnez l\'agence, le client et le véhicule.',
            'Ajoutez des lignes (+ Ajouter une ligne) en précisant le type (Main-d\'œuvre, Pièce, Consommable, Sous-traitance), la description, la quantité et le prix unitaire.',
            'Une fois le devis accepté par le client, cliquez sur « Valider » ou créez une « Nouvelle version » si le client demande une modification.',
            'Relancez en 1 clic un devis en attente directement sur WhatsApp depuis la liste.',
        ],
        fields: [
            { name: 'Niveau d\'urgence', desc: 'Permet d\'indiquer au client ce qui est Urgent (sécurité) vs Recommandé à prévoir.' },
            { name: 'Multi-versions', desc: 'Conserve l\'historique v1, v2... si le client négocie ou retire certaines réparations.' },
        ],
        example: 'Vous chiffrez un devis avec 2 lignes : « Main-d\'œuvre remplacement kit distribution (2h × 15 000 FCFA) » + « Kit distribution complet (1 × 85 000 FCFA) » = 115 000 FCFA HT.',
        tip: 'Faites toujours valider le devis avant de commander des pièces coûteuses ou d\'engager de gros travaux.',
    },
    {
        id: 'workshop',
        category: 'atelier',
        title: 'Atelier / Mes OR',
        route: '/atelier/mes-or',
        icon: 'bi-tools',
        badge: 'Vue mécanicien',
        summary: 'Espace dédié aux mécaniciens pour consulter uniquement les ordres de réparation qui leur sont assignés et suivre l\'avancement des tâches.',
        steps: [
            'Le mécanicien se connecte et ouvre « Atelier / Mes OR ».',
            'Il visualise la liste de ses interventions prioritaires, les notes de diagnostic et les tâches affectées.',
            'Il suit l\'exécution de chaque tâche et renseigne les observations techniques.',
        ],
        fields: [
            { name: 'Affectation', desc: 'Seuls les OR assignés au mécanicien (ou visibles selon ses permissions) apparaissent.' },
        ],
        example: 'Un mécanicien avec un rôle restreint n\'a pas accès à la facturation ni aux paramètres : il voit uniquement sa file de travail du jour dans « Atelier / Mes OR ».',
        tip: 'Attribuez le rôle « Mécanicien » dans Professionnels pour limiter automatiquement l\'interface à ce dont il a besoin.',
    },
    {
        id: 'inventory',
        category: 'finance',
        title: 'Stock & Pièces',
        route: '/stock',
        icon: 'bi-box-seam',
        badge: 'Inventaire',
        summary: 'Gérez votre catalogue de pièces détachées, consommables (huiles, filtres), prix d\'achat/vente, références et seuils d\'alerte.',
        steps: [
            'Ajoutez vos articles avec leur référence, désignation, quantité en stock, seuil d\'alerte et prix de vente.',
            'Surveillez les badges d\'alerte lorsque le stock passe sous le minimum.',
            'Ajustez les quantités lors des entrées ou sorties manuelles.',
        ],
        fields: [
            { name: 'Seuil d\'alerte', desc: 'Quantité minimale déclenchant un avertissement sur le Tableau de bord.' },
            { name: 'Prix d\'achat / vente', desc: 'Permet de calculer automatiquement votre marge sur chaque pièce.' },
        ],
        example: 'Article « Filtre à huile Bosch P324 », Stock : 12 unités, Seuil d\'alerte : 4, Prix achat : 3 500 FCFA, Prix vente : 6 500 FCFA.',
        tip: 'Renseignez toujours la référence constructeur/équipementier pour éviter les erreurs de compatibilité.',
    },
    {
        id: 'purchasing',
        category: 'finance',
        title: 'Approvisionnement',
        route: '/approvisionnement',
        icon: 'bi-truck',
        badge: 'Fournisseurs',
        summary: 'Gérez vos fournisseurs de pièces et suivez vos bons de commande d\'achat pour réapprovisionner l\'atelier.',
        steps: [
            'Enregistrez vos fournisseurs habituels (nom, contact, téléphone, conditions).',
            'Créez un bon de commande fournisseur en listant les pièces à commander.',
            'Réceptionnez la commande à la livraison pour mettre à jour le stock.',
        ],
        fields: [
            { name: 'Fournisseur', desc: 'Grossiste ou concessionnaire auprès duquel vous achetez vos pièces.' },
            { name: 'Statut commande', desc: 'Brouillon, Commandée, Reçue.' },
        ],
        example: 'Suite à une alerte stock bas, vous passez un bon de commande de 20 bidons d\'huile 5W30 chez « AutoPièces Cameroun ».',
        tip: 'Centraliser vos achats ici facilite le rapprochement avec vos factures fournisseurs en comptabilité.',
    },
    {
        id: 'invoices',
        category: 'finance',
        title: 'Factures & Paiements',
        route: '/factures',
        icon: 'bi-receipt',
        badge: 'Encaissement',
        summary: 'Générez les factures clients, enregistrez les paiements (espèces, Mobile Money, virement, carte), émettez des avoirs et relancez les impayés.',
        steps: [
            'Générez une facture à partir d\'un ordre de réparation ou créez-la directement.',
            'Enregistrez un règlement (partiel ou total) en précisant le mode de paiement.',
            'Téléchargez le PDF de la facture ou du reçu de paiement pour le remettre au client, ou relancez un impayé en 1 clic directement sur WhatsApp.',
            'En cas d\'erreur ou d\'annulation après émission, créez un Avoir (sans supprimer la facture comptable).',
        ],
        fields: [
            { name: 'Relance', desc: 'Envoie ou enregistre une relance pour une facture arrivée à échéance.' },
            { name: 'Avoir', desc: 'Document comptable officiel annulant tout ou partie d\'une facture validée.' },
        ],
        example: 'Facture #FAC-2026-042 de 115 000 FCFA : le client paie 65 000 FCFA par Orange Money aujourd\'hui (statut « Partiellement payée ») et solde 50 000 FCFA en espèces à la récupération du véhicule.',
        tip: 'Ne modifiez jamais une facture déjà remise au client ; utilisez toujours le bouton « Avoir ».',
    },
    {
        id: 'accounting',
        category: 'finance',
        title: 'Comptabilité',
        route: '/comptabilite',
        icon: 'bi-journal-bookmark',
        badge: 'Trésorerie',
        summary: 'Suivez les écritures de recettes et dépenses du garage, la TVA collectée/déductible et la clôture de caisse.',
        steps: [
            'Consultez le journal des encaissements et décaissements sur la période choisie.',
            'Saisissez les dépenses diverses du garage (loyer, électricité, outillage).',
            'Effectuez la clôture de caisse en fin de journée pour vérifier l\'écart entre caisse théorique et réelle.',
        ],
        fields: [
            { name: 'Clôture de caisse', desc: 'Verrouille les mouvements espèces de la journée et archive le solde.' },
        ],
        example: 'En fin de journée à 18h30, le caissier vérifie que les 145 000 FCFA en caisse correspondent exactement aux reçus enregistrés et valide la clôture.',
        tip: 'Effectuez la clôture de caisse chaque soir pour éviter tout décalage en fin de mois.',
    },
    {
        id: 'reports',
        category: 'finance',
        title: 'Rapports, Extraction CA & Balance Âgée',
        route: '/rapports',
        icon: 'bi-graph-up',
        badge: 'Comptabilité & CA',
        summary: 'Extrayez votre chiffre d\'affaires sur la période de votre choix et par client, suivez votre Balance Âgée Clients (factures payées, partielles et impayées) et exportez tout en CSV (Excel).',
        steps: [
            'Choisissez la période souhaitée (Date début → Date fin), filtrez éventuellement par Client ou par statut de paiement (Toutes, Impayées, Payées), puis cliquez sur « Filtrer ».',
            'Consultez l\'onglet « Chiffre d\'affaires par client » pour voir le total facturé, encaissé et restant dû de chaque client sur la période.',
            'Consultez la « Balance Âgée Clients (SYSCOHADA) » : liste détaillée de toutes les factures avec statut (Payée / Partielle / Impayée) et tranches d\'ancienneté (0–30 j, 31–60 j, 61–90 j, > 90 j).',
            'Cliquez sur « Exporter CSV (Excel) » pour télécharger immédiatement votre Balance Âgée ou votre extraction CA par client.',
        ],
        fields: [
            { name: 'Extraction CA par période & client', desc: 'Permet d\'isoler le chiffre d\'affaires entre deux dates précises, pour tous les clients ou un client spécifique.' },
            { name: 'Balance Âgée Clients', desc: 'État comptable récapitulant toutes les factures clients (payées et impayées) classées par ancienneté de retard.' },
            { name: 'Export CSV (Excel)', desc: 'Fichier compatible Excel avec encodage UTF-8 prêt pour votre comptable ou direction.' },
        ],
        example: 'En fin de trimestre, vous filtrez du 1er janvier au 31 mars sur le client « Société Alpha » : vous voyez immédiatement 12 factures dont 2 impayées de plus de 30 jours, et exportez la Balance Âgée en CSV.',
        tip: 'Consultez la Balance Âgée chaque semaine pour relancer vos impayés avant qu\'ils ne dépassent 60 jours.',
    },
    {
        id: 'agencies',
        category: 'admin',
        title: 'Agences (Multi-sites & Codes OR)',
        route: '/agences',
        icon: 'bi-building',
        badge: 'Multi-sites',
        summary: 'Créez et administrez plusieurs succursales avec un code propre à chaque agence (ex : YDE, GAR, DLA) qui distingue automatiquement les numéros d\'Ordres de Réparation.',
        steps: [
            'Cliquez sur « Nouvelle agence » pour ajouter une succursale (nom, code agence court comme YDE ou GAR, adresse, téléphone).',
            'Cliquez sur « Activer » sur une agence pour basculer votre espace de travail dessus.',
            'Chaque OR créé dans cette agence porte automatiquement son code (ex : OR-YDE-2026-00001 vs OR-GAR-2026-00001).',
        ],
        fields: [
            { name: 'Code agence (OR)', desc: 'Code court de 2 à 10 caractères (ex : YDE, GAR, DLA) inséré dans le numéro de chaque Ordre de Réparation.' },
            { name: 'Agence active', desc: 'Détermine dans quelle succursale sont créés vos nouveaux RDV, OR, réceptions et factures.' },
        ],
        example: 'Votre garage possède « Agence Yaoundé (code YDE) » et « Agence Garoua (code GAR) » : leurs OR sont numérotés OR-YDE-2026-00001 et OR-GAR-2026-00001 sans jamais se confondre.',
        tip: 'Vous pouvez modifier le code d\'une agence existante à tout moment ; les nouveaux OR utiliseront immédiatement le nouveau code.',
    },
    {
        id: 'professionals',
        category: 'admin',
        title: 'Professionnels (Équipe & Accès Menus)',
        route: '/professionnels',
        icon: 'bi-person-plus',
        badge: 'Accès sur-mesure',
        summary: 'Créez les comptes de vos collaborateurs (Compte + Fiche RH) et choisissez précisément, case par case, quels éléments du menu de gauche ils ont le droit de voir et d\'utiliser.',
        steps: [
            'Cliquez sur « Nouveau professionnel », renseignez son identité, son rôle métier et cochez uniquement les éléments du menu de gauche auxquels il doit accéder.',
            'Utilisez les raccourcis « Tout cocher », « Tout décocher » ou « Modèle du rôle » pour gagner du temps.',
            'À tout moment après la création, cliquez sur « Modifier » sur un professionnel pour cocher ou décocher ses accès aux menus (l\'effet est immédiat dans la barre latérale et protégé côté serveur).',
        ],
        fields: [
            { name: 'Accès aux menus (barre latérale gauche)', desc: 'Liste complète de tous les menus du garage à cocher/décocher individuellement pour chaque collaborateur.' },
            { name: 'Sécurité serveur', desc: 'Un collaborateur ne peut pas accéder par URL directe à un menu non coché (accès bloqué 403).' },
        ],
        example: 'Vous créez un compte pour « Paul (Mécanicien) » en cochant uniquement « Atelier / Mes OR », « Inspections (DVI) » et « Tutoriel & Guide » : il ne voit ni la caisse, ni les factures, ni les paramètres.',
        tip: 'Ne partagez jamais un compte administrateur unique ; créez un compte nominatif avec ses menus cochés pour chaque employé.',
    },
    {
        id: 'hr',
        category: 'admin',
        title: 'Pointage, Avances & Bulletins de Paie (RH)',
        route: '/rh',
        icon: 'bi-person-badge',
        badge: 'Paie & Pointage',
        summary: 'Pointage en 1 clic avec tolérance de retard et heures supplémentaires automatiques, gestion des avances sur salaire / primes, génération de bulletins PDF, paiement enregistré en dépense et envoi WhatsApp.',
        steps: [
            'Dans « Pointage », cliquez sur « Maintenant » à l\'arrivée/départ ou changez le statut (Présent, Retard, Absent, Congé, Permission).',
            'Dans « Avances & Primes », enregistrez les acomptes de mi-mois ou primes (transport, rendement) : ils sont automatiquement intégrés au Net à payer.',
            'Dans « Paie & Bulletins », cliquez sur « Générer / Actualiser les bulletins », puis cliquez sur « Payer » (Espèces, Mobile Money, Virement), téléchargez le PDF ou envoyez le récapitulatif sur WhatsApp.',
        ],
        fields: [
            { name: 'Tolérance & Heures Sup', desc: 'Les retards inférieurs à la tolérance (10 min par défaut) ne sont pas pénalisés, et les départs après l\'heure de fin génèrent des heures supplémentaires.' },
            { name: 'Paiement -> Dépense auto', desc: 'Marquer un bulletin comme Payé enregistre automatiquement la sortie en Dépenses (catégorie Salaires).' },
        ],
        example: 'Un mécanicien prend 25 000 FCFA d\'avance le 15 du mois et fait 2h sup. En fin de mois, vous générez son bulletin, validez le paiement en Mobile Money et lui envoyez le récapitulatif sur WhatsApp.',
        tip: 'Configurez vos horaires de travail et le taux de retenue dans Paramètres Espace.',
    },
    {
        id: 'messaging',
        category: 'admin',
        title: 'Messagerie',
        route: '/messagerie',
        icon: 'bi-chat-dots',
        badge: 'Communication',
        summary: 'Échangez en interne entre membres du garage ou répondez aux messages liés aux dossiers et notifications.',
        steps: [
            'Ouvrez la messagerie ou cliquez sur la cloche de notifications dans la barre du haut.',
            'Rédigez votre message et joignez des fichiers si nécessaire (photos de pièce, bon de livraison).',
        ],
        fields: [
            { name: 'Réponse rapide', desc: 'Accessible directement depuis les notifications en haut de l\'écran.' },
        ],
        example: 'Le réceptionniste envoie la photo d\'une carte grise au magasinier pour qu\'il commande la bonne référence de plaquettes.',
        tip: 'Le badge rouge sur la cloche indique le nombre de messages non lus.',
    },
    {
        id: 'after-sales',
        category: 'admin',
        title: 'Après-vente',
        route: '/apres-vente',
        icon: 'bi-award',
        badge: 'Garanties & SAV',
        summary: 'Suivez les garanties sur les réparations effectuées, les retours SAV et la satisfaction client après restitution du véhicule.',
        steps: [
            'Enregistrez un dossier SAV lorsqu\'un client revient sous garantie.',
            'Reliez-le au client/OR d\'origine et suivez sa résolution.',
        ],
        fields: [
            { name: 'Garantie', desc: 'Durée ou kilométrage couvert après une intervention.' },
        ],
        example: 'Un alternateur remplacé il y a 2 mois présente un défaut : vous ouvrez un ticket SAV rattaché à la facture initiale pour prise en charge garantie.',
        tip: 'Un bon suivi après-vente fidélise les clients et évite les litiges.',
    },
    {
        id: 'settings',
        category: 'admin',
        title: 'Paramètres de l\'espace & Affiche QR Comptoir',
        route: '/parametres-espace',
        icon: 'bi-gear',
        badge: 'Configuration',
        summary: 'Personnalisez l\'identité de votre garage (logo, coordonnées, mentions légales, horaires RH), activez ou masquez le module Assurances & Sinistres, et imprimez votre Affiche QR Code A4 de comptoir.',
        steps: [
            'Téléversez le logo de votre garage (affiché en haut à gauche, sur votre vitrine publique et sur vos PDF).',
            'Mettez à jour l\'adresse, le NIF/RCCM, l\'email et les mentions de pied de facture.',
            'Cochez ou décochez « Afficher le module Assurances & Sinistres » selon que votre atelier traite ou non des dossiers d\'assurance.',
            'Cliquez sur « Télécharger mon affiche QR Code (A4) » pour imprimer et afficher le QR Code de votre garage à l\'accueil (accès direct à votre vitrine, prise de RDV et WhatsApp).',
        ],
        fields: [
            { name: 'Logo & Vitrine publique', desc: 'Utilisé sur la barre latérale, les devis/factures PDF et votre page publique /garage/{slug}.' },
            { name: 'Affiche QR Code (A4)', desc: 'Studio imprimable avec QR Code généré localement pour votre comptoir ou vitrine.' },
            { name: 'Module Assurances & Sinistres', desc: 'Option pour afficher ou masquer ce module dans le menu de gauche.' },
        ],
        example: 'Vous ajoutez votre logo, masquez le module Assurances dont vous n\'avez pas besoin, et imprimez l\'affiche A4 QR Code pour la coller au comptoir de réception.',
        tip: 'Complétez vos mentions légales et votre logo dès le premier jour pour obtenir le badge « Pro Vérifié MboaCar ».',
    },
    {
        id: 'affiliation',
        category: 'admin',
        title: 'Affiliation',
        route: '/affiliation',
        icon: 'bi-ticket-perforated',
        badge: 'Parrainage',
        summary: 'Partagez votre code de parrainage avec d\'autres garages : le filleul bénéficie d\'une réduction sur sa 1re facture d\'abonnement et vous recevez votre commission.',
        steps: [
            'Copiez votre code ou lien de parrainage unique.',
            'Transmettez-le à un confrère pour qu\'il le saisisse à l\'inscription dans « Code promo / Parrainage ».',
            'Selon le réglage de la plateforme, votre commission est créditée soit dès l\'inscription du filleul, soit dès son 1er paiement d\'abonnement.',
            'Utilisez ensuite votre solde d\'affiliation pour payer votre propre abonnement.',
        ],
        fields: [
            { name: 'Réduction filleul', desc: 'Remise appliquée automatiquement sur la 1re facture d\'abonnement du garage parrainé.' },
            { name: 'Statut filleul', desc: 'En attente (avant 1er paiement) ou Crédité (commission versée dans votre solde).' },
        ],
        example: 'Un confrère s\'inscrit avec votre code : il profite de -5 000 FCFA sur sa 1re facture d\'abonnement, et dès qu\'il paie son 1er abonnement, votre solde d\'affiliation est crédité automatiquement.',
        tip: 'Vérifiez les éventuelles alertes d\'affiliation affichées en haut de votre espace.',
    },
    {
        id: 'subscription',
        category: 'admin',
        title: 'Abonnement',
        route: '/abonnement',
        icon: 'bi-credit-card',
        badge: 'Facturation SaaS',
        summary: 'Consultez votre formule actuelle, le temps restant sur votre essai ou abonnement, vos éventuelles réductions parrainage, et renouvelez ou payez via SaSPay ou votre solde d\'affiliation.',
        steps: [
            'Vérifiez la date d\'expiration ou le compte à rebours affiché dans la barre supérieure.',
            'Si vous avez été parrainé à l\'inscription, la réduction filleul s\'applique automatiquement sur votre 1er paiement.',
            'Payez par Mobile Money / Carte (SaSPay) ou avec votre solde d\'affiliation avant l\'échéance pour éviter le mode lecture seule (support WhatsApp direct disponible en cas de besoin).',
        ],
        fields: [
            { name: 'Mode lecture seule', desc: 'Si l\'abonnement expire, seul le menu Abonnement reste accessible pour régulariser.' },
            { name: 'Réduction parrainage', desc: 'Déduite automatiquement du tarif mensuel lors de la toute première souscription payante.' },
        ],
        example: 'Abonnement à 10 000 FCFA/mois avec un code parrain donnant -5 000 FCFA : votre 1re facture vous coûte seulement 5 000 FCFA.',
        tip: 'Renouvelez avant la fin du compte à rebours pour ne jamais bloquer vos réceptionnistes.',
    },
    {
        id: 'marketplace',
        category: 'marketplace',
        title: 'Marketplace (Pièces, Voitures à vendre & Fiche Pare-brise QR)',
        route: '/marketplace-gestion/produits',
        icon: 'bi-shop',
        badge: 'Pièces & Voitures',
        summary: 'Vendez vos pièces détachées ET vos voitures d\'occasion ou neuves sur la Marketplace publique, générez des fiches A4 QR de pare-brise, partagez en 1 clic sur WhatsApp et gérez vos commandes.',
        steps: [
            'Ouvrez « Marketplace > Mes produits » puis cliquez sur « Vendre une pièce » ou « Vendre une voiture » (marque, modèle, année, kilométrage, carburant, boîte, ville, photos optimisées automatiquement).',
            'Pour chaque voiture en vente, cliquez sur « Fiche pare-brise » pour ouvrir le Studio A4 imprimable avec QR Code (3 thèmes, photo, téléchargement PNG) à poser sur le véhicule en parc.',
            'Partagez vos annonces et votre vitrine garage (/garage/{slug}) en 1 clic sur WhatsApp ou par lien copié (avec aperçu photo & prix automatique), et marquez une voiture « Vendu » en 1 clic une fois cédée.',
            'Côté acheteurs publics : filtres dédiés voitures (prix max, carburant, boîte, ville), comparateur jusqu\'à 3 véhicules, estimateur de mensualité, demande de visite/essai et alerte recherche acheteur.',
            'Depuis « Stock & Pièces » ou « Devis », utilisez le bouton « B2B » pour trouver des pièces en stock chez d\'autres garages MboaCar, et suivez vos ventes dans « Marketplace > Commandes ».',
        ],
        fields: [
            { name: 'Vendre une voiture / Fiche pare-brise A4', desc: 'Annonce dédiée véhicule avec fiche imprimable A4 + QR Code renvoyant vers la page détaillée en ligne.' },
            { name: 'Badge Pro Vérifié MboaCar', desc: 'Affiché automatiquement sur les garages actifs ayant complété leur profil pour rassurer les acheteurs.' },
            { name: 'Badge rouge Commandes', desc: 'Indique le nombre de commandes Marketplace en attente de traitement par votre garage.' },
        ],
        example: 'Vous publiez une Toyota RAV4 2019 à vendre, imprimez sa Fiche Pare-brise A4 avec QR Code et la partagez sur WhatsApp. Un acheteur scanne le QR sur votre parc, estime sa mensualité et vous envoie une demande de visite.',
        tip: 'Gardez vos stocks et statuts « Vendu » à jour pour maintenir la confiance des acheteurs et éviter les annulations.',
    },
];

const filteredSections = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    return sections.filter((s) => {
        const matchCategory = activeCategory.value === 'all' || s.category === activeCategory.value;
        if (!matchCategory) return false;
        if (!q) return true;
        return (
            s.title.toLowerCase().includes(q)
            || s.summary.toLowerCase().includes(q)
            || s.example.toLowerCase().includes(q)
            || s.steps.some((st) => st.toLowerCase().includes(q))
        );
    });
});
</script>

<template>
    <Head title="Tutoriel & Documentation" />
    <TenantLayout>
        <!-- En-tête Documentation -->
        <div class="card border-0 shadow-sm mb-4 bg-primary text-white">
            <div class="card-body p-4">
                <div class="row align-items-center g-3">
                    <div class="col-lg-7">
                        <span class="badge bg-white text-primary mb-2">Documentation officielle</span>
                        <h1 class="h3 fw-bold mb-1">Guide complet &amp; Tutoriel MboaCar</h1>
                        <p class="mb-0 opacity-75 small">
                            Découvrez le fonctionnement détaillé de chaque menu avec des étapes concrètes, des définitions de champs et des exemples réels pour bien démarrer.
                        </p>
                    </div>
                    <div class="col-lg-5">
                        <div class="input-group">
                            <span class="input-group-text bg-white border-0"><i class="bi bi-search text-muted"></i></span>
                            <input
                                v-model="searchQuery"
                                type="search"
                                class="form-control border-0"
                                placeholder="Rechercher un menu, un champ, un exemple..."
                            />
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filtres rapides par catégorie -->
        <div class="d-flex flex-wrap gap-2 mb-4">
            <button
                v-for="cat in categories"
                :key="cat.id"
                type="button"
                class="btn btn-sm"
                :class="activeCategory === cat.id ? 'btn-primary' : 'btn-outline-secondary bg-white'"
                @click="activeCategory = cat.id"
            >
                {{ cat.label }}
            </button>
        </div>

        <div class="row g-4">
            <!-- Sommaire latéral -->
            <div class="col-lg-3 d-none d-lg-block">
                <div class="card border-0 shadow-sm position-sticky" style="top: 85px; z-index: 10;">
                    <div class="card-header bg-white fw-bold small py-3">
                        <i class="bi bi-list-ul me-1 text-primary"></i>Sommaire ({{ filteredSections.length }})
                    </div>
                    <div class="list-group list-group-flush small" style="max-height: calc(100vh - 150px); overflow-y: auto;">
                        <a href="#workflow-complet" class="list-group-item list-group-item-action fw-semibold text-primary">
                            <i class="bi bi-signpost-split me-2"></i>Parcours complet (A → Z)
                        </a>
                        <a
                            v-for="sec in filteredSections"
                            :key="sec.id"
                            :href="`#doc-${sec.id}`"
                            class="list-group-item list-group-item-action d-flex align-items-center gap-2"
                        >
                            <i :class="`bi ${sec.icon} text-muted`"></i>
                            <span>{{ sec.title }}</span>
                        </a>
                    </div>
                </div>
            </div>

            <!-- Contenu Documentation -->
            <div class="col-lg-9">
                <!-- Parcours recommandé de A à Z -->
                <div id="workflow-complet" class="card border-0 shadow-sm mb-4 border-start border-4 border-primary" style="scroll-margin-top: 90px;">
                    <div class="card-body p-4">
                        <h2 class="h5 fw-bold mb-2">
                            <i class="bi bi-signpost-split text-primary me-2"></i>Parcours type d'un véhicule (de A à Z)
                        </h2>
                        <p class="text-muted small mb-3">
                            Voici l'ordre logique recommandé pour traiter un client du début à la fin sans ressaisir d'informations :
                        </p>
                        <div class="row g-2 small">
                            <div class="col-md-3">
                                <div class="p-2 rounded bg-light border h-100">
                                    <div class="fw-bold text-primary">1. Client &amp; Véhicule</div>
                                    <div class="text-muted">Créez le client et sa plaque (ex: LT 237 AA, 92 400 km).</div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="p-2 rounded bg-light border h-100">
                                    <div class="fw-bold text-primary">2. RDV / Réception</div>
                                    <div class="text-muted">Notez le kilométrage, carburant, photos et prêt courtoisie.</div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="p-2 rounded bg-light border h-100">
                                    <div class="fw-bold text-primary">3. OR &amp; Devis</div>
                                    <div class="text-muted">Saisissez diagnostic + tâches dès la création de l'OR, puis chiffrez le devis.</div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="p-2 rounded bg-light border h-100">
                                    <div class="fw-bold text-primary">4. Facture &amp; SAV</div>
                                    <div class="text-muted">Facturez, encaissez et suivez la garantie en Après-vente.</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Aucun résultat -->
                <div v-if="filteredSections.length === 0" class="card border-0 shadow-sm">
                    <div class="card-body text-center py-5 text-muted">
                        <i class="bi bi-search fs-2 d-block mb-2"></i>
                        Aucun module ne correspond à « {{ searchQuery }} ».
                    </div>
                </div>

                <!-- Cartes de documentation par menu -->
                <div
                    v-for="sec in filteredSections"
                    :id="`doc-${sec.id}`"
                    :key="sec.id"
                    class="card border-0 shadow-sm mb-4"
                    style="scroll-margin-top: 90px;"
                >
                    <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
                        <div class="d-flex align-items-center gap-2">
                            <span class="rounded bg-primary bg-opacity-10 text-primary p-2 d-inline-flex align-items-center justify-content-center">
                                <i :class="`bi ${sec.icon} fs-5`"></i>
                            </span>
                            <div>
                                <h2 class="h5 fw-bold mb-0">{{ sec.title }}</h2>
                                <span class="badge bg-light text-secondary border">{{ sec.badge }}</span>
                            </div>
                        </div>
                        <Link :href="sec.route" class="btn btn-outline-primary btn-sm">
                            Ouvrir ce menu <i class="bi bi-arrow-right ms-1"></i>
                        </Link>
                    </div>
                    <div class="card-body p-4">
                        <p class="mb-3">{{ sec.summary }}</p>

                        <h3 class="h6 fw-bold text-uppercase text-muted small mb-2">Comment l'utiliser étape par étape</h3>
                        <ol class="small ps-3 mb-3">
                            <li v-for="(step, idx) in sec.steps" :key="idx" class="mb-1">{{ step }}</li>
                        </ol>

                        <div v-if="sec.fields?.length" class="mb-3">
                            <h3 class="h6 fw-bold text-uppercase text-muted small mb-2">Champs &amp; notions clés</h3>
                            <div class="row g-2">
                                <div v-for="(field, fIdx) in sec.fields" :key="fIdx" class="col-md-6">
                                    <div class="p-2 rounded bg-light border small h-100">
                                        <span class="fw-semibold text-dark">{{ field.name }} :</span>
                                        <span class="text-muted">{{ field.desc }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="alert alert-primary bg-primary bg-opacity-10 border-0 small mb-2">
                            <div class="fw-bold mb-1"><i class="bi bi-lightbulb me-1"></i>Exemple concret</div>
                            <div>{{ sec.example }}</div>
                        </div>

                        <div class="small text-muted">
                            <i class="bi bi-info-circle me-1 text-primary"></i><strong>Astuce :</strong> {{ sec.tip }}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </TenantLayout>
</template>
