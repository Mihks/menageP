<?php
/**
 * Convertit les feuilles extraites d'un fichier en lignes prêtes à insérer.
 *
 * Profils :
 *   - compta    : ventes -> accounting_sales, sorties -> cash_expenses
 *   - commandes : -> commande
 *   - services  : -> service
 *   - auto      : détection par en-têtes et nom de feuille (défaut)
 */
final class ImportMapper
{
    private PDO $pdo;
    /** @var array<int,string> */
    private array $warnings = [];
    /** @var array<int,array{id:int,nom:string}>|null */
    private ?array $services = null;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /** @return array{targets:array,summary:array,warnings:array,sheet_types:array} */
    public function map(array $parsed, string $profile = 'auto'): array
    {
        $this->warnings = [];
        $targets = [];
        $summary = [];
        $sheetTypes = [];
        $pendingSheets = [];

        foreach ($parsed['sheets'] as $sheet) {
            $detected = $this->detectType($sheet);

            if ($profile === 'compta') {
                // Le profil comptable force tout vers les tables comptables,
                // mais conserve la détection des synthèses, sorties et ventes
                // en attente (ces dernières servant à la déduplication).
                $type = in_array($detected, ['summary', 'compta_expenses', 'compta_pending'], true)
                    ? $detected
                    : 'compta_sales';
            } else {
                $type = $profile === 'auto' ? $detected : $profile;
            }

            $sheetTypes[] = ['name' => $sheet['name'], 'type' => $type, 'rows' => count($sheet['rows'])];

            // Les feuilles « ventes en attente » sont traitées en dernier :
            // ce sont souvent des doublons de la feuille « Ventes ».
            if ($type === 'compta_pending') {
                $pendingSheets[] = $sheet;
                continue;
            }

            if ($type === 'summary') {
                foreach ($sheet['rows'] as $row) {
                    $label = trim((string)($row['Champ'] ?? ''));
                    $value = trim((string)($row['Valeur'] ?? ''));
                    if ($label !== '') {
                        $summary[$label] = $value;
                    }
                }
                continue;
            }

            if ($type === 'compta_sales' || $type === 'compta_pending') {
                $this->appendSales($sheet, $targets, $type === 'compta_pending');
                continue;
            }

            if ($type === 'compta_expenses') {
                $this->appendExpenses($sheet, $targets);
                continue;
            }

            if ($type === 'commandes') {
                $this->appendCommandes($sheet, $targets);
                continue;
            }

            if ($type === 'services') {
                $this->appendServices($sheet, $targets);
                continue;
            }

            $this->warnings[] = 'Feuille « ' . $sheet['name'] . ' » : type de données non reconnu (' . count($sheet['rows']) . ' lignes ignorées).';
        }

        foreach ($pendingSheets as $sheet) {
            $this->appendSales($sheet, $targets, true);
        }

        return [
            'targets' => $targets,
            'summary' => $summary,
            'warnings' => $this->warnings,
            'sheet_types' => $sheetTypes,
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Détection                                                           */
    /* ------------------------------------------------------------------ */

    private function detectType(array $sheet): string
    {
        $name = $this->normalize($sheet['name']);
        $headers = [];
        foreach ($sheet['headers'] as $header) {
            $headers[] = $this->normalize((string)$header);
        }
        $has = static function (array $aliases) use ($headers): bool {
            foreach ($aliases as $alias) {
                foreach ($headers as $header) {
                    if ($header === $alias || strpos($header, $alias) !== false) {
                        return true;
                    }
                }
            }
            return false;
        };

        $hasDate = $has(['date', 'datedevente', 'datevente', 'jour']);
        $hasAmount = $has(['montant', 'amount', 'prix', 'total']);
        $hasClient = $has(['client', 'nomclient']);
        $hasActivity = $has(['activite', 'service', 'categorie']);
        $hasExpenseSignal = $has(['employe', 'laverie', 'mode', 'categorie']);
        $hasOrderSignal = $has(['quantite', 'qte', 'matricule', 'datedelivraison']);

        if (strpos($name, 'synth') !== false || $has(['indicateur', 'champ', 'valeur'])) {
            return 'summary';
        }

        if ($has(['numeros', 'numero', 'reference', 'statut', 'status']) && $hasDate && $hasAmount && ($hasClient || $hasActivity)) {
            return 'compta_sales';
        }

        if ($hasExpenseSignal && $hasDate && $hasAmount && !$hasClient) {
            return 'compta_expenses';
        }

        if (strpos($name, 'attente') !== false && $hasDate && $hasClient && $hasAmount) {
            return 'compta_pending';
        }

        if (strpos($name, 'vente') !== false || strpos($name, 'sale') !== false) {
            return 'compta_sales';
        }

        if (strpos($name, 'sortie') !== false || strpos($name, 'expense') !== false) {
            return 'compta_expenses';
        }

        if ($hasOrderSignal && $hasClient && $hasAmount) {
            return 'commandes';
        }

        if ($has(['services', 'nomservice', 'prixservice']) && $hasAmount) {
            return 'services';
        }

        if ($hasDate && $hasClient && $hasAmount) {
            return 'compta_sales';
        }

        return 'unknown';
    }

    /* ------------------------------------------------------------------ */
    /* Ventes / sorties comptables                                         */
    /* ------------------------------------------------------------------ */

    private function appendSales(array $sheet, array &$targets, bool $forcedPending): void
    {
        $columns = ['source_ref', 'sale_date', 'activity', 'client_name', 'details', 'customer_phone', 'amount', 'status', 'source_fingerprint'];
        $this->initTarget($targets, 'accounting_sales', $columns);
        $seen = &$this->seenRef($targets, 'accounting_sales');
        $seenNatural = &$this->seenNaturalRef($targets, 'accounting_sales');

        foreach ($sheet['rows'] as $row) {
            $date = $this->normalizeDate($this->pick($row, ['date', 'date vente', 'jour', 'datecmde']));
            $amountRaw = $this->pick($row, ['montant', 'montant fcfa', 'amount', 'total']);
            $amount = $this->normalizeAmount($amountRaw);
            if ($date === '' || $amount === null) {
                $targets['accounting_sales']['skipped'][] = ['reason' => 'Date ou montant manquant', 'row' => $row];
                continue;
            }

            $activity = $this->pick($row, ['activite', 'service', 'type']);
            $client = $this->pick($row, ['client', 'nom client', 'nom']);
            $details = $this->pick($row, ['detail', 'details', 'description']);
            $reference = $this->pick($row, ['numero', 'numéro', 'reference', 'ref', 'num']);
            $status = $forcedPending
                ? 'En attente'
                : $this->normalizeStatus($this->pick($row, ['statut', 'status', 'etat', 'paiement']));

            $phone = $this->pick($row, ['telephone', 'téléphone', 'tel', 'phone', 'numero telephone']);
            if ($phone === '' && $this->looksLikePhone($reference)) {
                $phone = $reference;
                $reference = '';
            }
            if ($phone === '') {
                $phone = $this->findPhone(array_values($row));
            }

            // Deux clés : la référence de vente quand elle existe, et la clé
            // naturelle (date + activité + client + détail + montant) qui permet
            // d'éliminer les feuilles « ventes en attente » redondantes.
            $naturalFingerprint = $this->fingerprint([$date, $activity, $client, $details, (string)$amount]);
            $fingerprint = $reference !== ''
                ? $this->fingerprint(['ref', $reference])
                : $naturalFingerprint;

            if (isset($seen[$fingerprint]) || isset($seenNatural[$naturalFingerprint]) || ($reference !== '' && isset($seen['ref:' . $reference]))) {
                $targets['accounting_sales']['skipped'][] = ['reason' => 'Doublon (référence ou ligne déjà présente)', 'row' => $row];
                continue;
            }

            $seen[$fingerprint] = true;
            $seenNatural[$naturalFingerprint] = true;
            if ($reference !== '') {
                $seen['ref:' . $reference] = true;
            }

            $targets['accounting_sales']['rows'][] = [
                'source_ref' => $reference !== '' ? $reference : null,
                'sale_date' => $date,
                'activity' => $activity !== '' ? $activity : null,
                'client_name' => $client !== '' ? $client : null,
                'details' => $details !== '' ? $details : null,
                'customer_phone' => $phone !== '' ? $phone : null,
                'amount' => $amount,
                'status' => $status !== '' ? $status : null,
                'source_fingerprint' => $fingerprint,
            ];
        }
    }

    private function appendExpenses(array $sheet, array &$targets): void
    {
        $columns = ['expense_date', 'laundry', 'category', 'employee', 'details', 'amount', 'payment_method', 'source_fingerprint'];
        $this->initTarget($targets, 'cash_expenses', $columns);
        $seen = &$this->seenRef($targets, 'cash_expenses');

        foreach ($sheet['rows'] as $row) {
            $date = $this->normalizeDate($this->pick($row, ['date', 'date sortie', 'jour']));
            $amount = $this->normalizeAmount($this->pick($row, ['montant', 'montant fcfa', 'amount']));
            if ($date === '' || $amount === null) {
                $targets['cash_expenses']['skipped'][] = ['reason' => 'Date ou montant manquant', 'row' => $row];
                continue;
            }

            $laundry = $this->pick($row, ['laverie', 'laundry', 'agence']);
            $category = $this->pick($row, ['categorie', 'catégorie', 'category']);
            $employee = $this->pick($row, ['employe', 'employé', 'employee']);
            $details = $this->pick($row, ['detail', 'details', 'description']);
            $payment = $this->pick($row, ['mode', 'mode paiement', 'payment', 'paymentmethod']);

            $fingerprint = $this->fingerprint([$date, $laundry, $category, $employee, $details, (string)$amount, $payment]);
            if (isset($seen[$fingerprint])) {
                $targets['cash_expenses']['skipped'][] = ['reason' => 'Doublon (ligne déjà présente)', 'row' => $row];
                continue;
            }
            $seen[$fingerprint] = true;

            $targets['cash_expenses']['rows'][] = [
                'expense_date' => $date,
                'laundry' => $laundry !== '' ? $laundry : null,
                'category' => $category !== '' ? $category : null,
                'employee' => $employee !== '' ? $employee : null,
                'details' => $details !== '' ? $details : null,
                'amount' => $amount,
                'payment_method' => $payment !== '' ? $payment : null,
                'source_fingerprint' => $fingerprint,
            ];
        }
    }

    /* ------------------------------------------------------------------ */
    /* Commandes / services                                                */
    /* ------------------------------------------------------------------ */

    private function appendCommandes(array $sheet, array &$targets): void
    {
        $columns = ['id', 'matricule', 'nom_client', 'tel_client', 'date_cmde', 'date_livraison', 'quantite', 'prix', 'avance', 'remise', 'etat', 'id_service', 'source', 'sync_status', 'updated_at'];
        $this->initTarget($targets, 'commande', $columns);
        $seen = &$this->seenRef($targets, 'commande');

        foreach ($sheet['rows'] as $row) {
            $nom = $this->pick($row, ['nom client', 'client', 'nom']);
            $tel = $this->pick($row, ['telephone', 'téléphone', 'tel', 'phone']);
            $date = $this->normalizeDate($this->pick($row, ['date cmde', 'date', 'date commande']));
            if ($nom === '' || $tel === '' || $date === '') {
                $targets['commande']['skipped'][] = ['reason' => 'Nom, téléphone ou date manquant', 'row' => $row];
                continue;
            }

            $serviceName = $this->pick($row, ['service', 'activite', 'detail', 'details']);
            if (strpos($serviceName, '·') !== false) {
                $serviceName = trim(explode('·', $serviceName)[0]);
            }
            $serviceId = $this->resolveServiceId($serviceName);
            if ($serviceId === null) {
                $targets['commande']['skipped'][] = ['reason' => 'Service inconnu : ' . ($serviceName !== '' ? $serviceName : '(vide)'), 'row' => $row];
                continue;
            }

            $quantite = $this->normalizeAmount($this->pick($row, ['quantite', 'qte', 'quantité'])) ?? 1.0;
            $prixUnitaire = $this->servicePrice($serviceId);
            $prix = $this->normalizeAmount($this->pick($row, ['montant', 'prix', 'total'])) ?? ($prixUnitaire * $quantite);
            $livraison = $this->normalizeDate($this->pick($row, ['date livraison', 'livraison']));
            $statut = $this->normalizeStatus($this->pick($row, ['statut', 'etat', 'status']));
            $etat = $livraison !== '' || stripos($statut, 'termin') !== false || stripos($statut, 'pay') !== false ? 'Terminé' : 'En cours';
            $matricule = $this->pick($row, ['matricule', 'reference', 'numero']);
            $fingerprint = $this->fingerprint([$date, $nom, $tel, $serviceName, (string)$quantite, (string)$prix]);
            if (isset($seen[$fingerprint])) {
                $targets['commande']['skipped'][] = ['reason' => 'Doublon (commande déjà présente)', 'row' => $row];
                continue;
            }
            $seen[$fingerprint] = true;

            $targets['commande']['rows'][] = [
                'id' => $this->uuid(),
                'matricule' => $matricule !== '' ? $matricule : null,
                'nom_client' => $nom,
                'tel_client' => $tel,
                'date_cmde' => $date,
                'date_livraison' => $livraison !== '' ? $livraison : null,
                'quantite' => $quantite,
                'prix' => $prix,
                'avance' => $this->normalizeAmount($this->pick($row, ['avance'])) ?? 0,
                'remise' => $this->normalizeAmount($this->pick($row, ['remise'])) ?? 0,
                'etat' => $etat,
                'id_service' => $serviceId,
                'source' => 'import',
                'sync_status' => 'pending_local',
                'updated_at' => date('Y-m-d H:i:s'),
            ];
        }
    }

    private function appendServices(array $sheet, array &$targets): void
    {
        $columns = ['uuid', 'nom_service', 'prix_service', 'create_at', 'dispo', 'updated_at', 'source', 'sync_status'];
        $this->initTarget($targets, 'service', $columns);
        $seen = &$this->seenRef($targets, 'service');
        $existing = [];
        foreach ($this->services() as $service) {
            $existing[$this->normalize($service['nom'])] = true;
        }

        foreach ($sheet['rows'] as $row) {
            $nom = $this->pick($row, ['nom service', 'service', 'nom', 'designation']);
            $prix = $this->normalizeAmount($this->pick($row, ['prix service', 'prix', 'tarif', 'montant']));
            if ($nom === '' || $prix === null) {
                $targets['service']['skipped'][] = ['reason' => 'Nom ou prix manquant', 'row' => $row];
                continue;
            }
            $key = $this->normalize($nom);
            if (isset($existing[$key]) || isset($seen[$key])) {
                $targets['service']['skipped'][] = ['reason' => 'Service déjà existant', 'row' => $row];
                continue;
            }
            $seen[$key] = true;

            $targets['service']['rows'][] = [
                'uuid' => $this->uuid(),
                'nom_service' => $nom,
                'prix_service' => (int)round($prix),
                'create_at' => date('Y-m-d'),
                'dispo' => 1,
                'updated_at' => date('Y-m-d H:i:s'),
                'source' => 'import',
                'sync_status' => 'pending_local',
            ];
        }
    }

    /* ------------------------------------------------------------------ */
    /* Helpers                                                             */
    /* ------------------------------------------------------------------ */

    private function initTarget(array &$targets, string $table, array $columns): void
    {
        if (!isset($targets[$table])) {
            $targets[$table] = ['columns' => $columns, 'rows' => [], 'skipped' => [], 'seen' => [], 'seen_natural' => []];
        }
    }

    /** @return array<string,bool> */
    private function &seenRef(array &$targets, string $table): array
    {
        if (!isset($targets[$table]['seen'])) {
            $targets[$table]['seen'] = [];
        }
        return $targets[$table]['seen'];
    }

    /** @return array<string,bool> */
    private function &seenNaturalRef(array &$targets, string $table): array
    {
        if (!isset($targets[$table]['seen_natural'])) {
            $targets[$table]['seen_natural'] = [];
        }
        return $targets[$table]['seen_natural'];
    }

    private function normalize(string $value): string
    {
        $value = preg_replace('/[\x{0300}-\x{036f}]/u', '', mb_strtolower(trim($value), 'UTF-8')) ?? '';
        $value = strtr($value, [
            'à' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'û' => 'u', 'ü' => 'u', 'ù' => 'u',
            'ç' => 'c', 'ñ' => 'n', 'œ' => 'oe', '’' => "'",
        ]);
        return preg_replace('/[^a-z0-9]+/', '', $value) ?? '';
    }

    /** @param array<int,string> $aliases */
    private function pick(array $row, array $aliases): string
    {
        $normalized = [];
        foreach ($row as $header => $value) {
            $normalized[$this->normalize((string)$header)] = trim((string)$value);
        }

        foreach ($aliases as $alias) {
            $key = $this->normalize($alias);
            if (isset($normalized[$key]) && $normalized[$key] !== '') {
                return $normalized[$key];
            }
        }
        foreach ($aliases as $alias) {
            $key = $this->normalize($alias);
            foreach ($normalized as $header => $value) {
                if ($value !== '' && ($key === '' || strpos($header, $key) !== false)) {
                    return $value;
                }
            }
        }
        return '';
    }

    private function normalizeDate(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $value)) {
            return substr($value, 0, 10);
        }
        $formats = ['d/m/Y', 'd-m-Y', 'd.m.Y', 'm/d/Y', 'Y/m/d', 'd M Y', 'd F Y'];
        foreach ($formats as $format) {
            $date = DateTimeImmutable::createFromFormat('!' . $format, $value);
            if ($date !== false) {
                return $date->format('Y-m-d');
            }
        }
        try {
            return (new DateTimeImmutable($value))->format('Y-m-d');
        } catch (Exception $e) {
            return '';
        }
    }

    private function normalizeAmount(string $value): ?int
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        $value = str_replace(["\u{00a0}", ' ', "'", ' ', 'FCFA', 'fcfa', 'CFA'], '', $value);
        $value = preg_replace('/[^0-9,.\-]/', '', $value) ?? '';
        if ($value === '' || $value === '-') {
            return null;
        }
        if (strpos($value, ',') !== false) {
            $parts = explode(',', $value);
            $value = count($parts) > 2
                ? str_replace(',', '', $value)
                : rtrim($parts[0], '.') . '.' . $parts[1];
        }
        if (!is_numeric($value)) {
            return null;
        }
        return (int)round((float)$value);
    }

    private function normalizeStatus(string $value): string
    {
        $normalized = $this->normalize($value);
        if (strpos($normalized, 'paye') !== false || strpos($normalized, 'paid') !== false) {
            return 'Payé';
        }
        if (strpos($normalized, 'attente') !== false || strpos($normalized, 'pending') !== false) {
            return 'En attente';
        }
        if (strpos($normalized, 'termine') !== false) {
            return 'Terminé';
        }
        return trim($value);
    }

    private function looksLikePhone(string $value): bool
    {
        return (bool)preg_match('/^\+?(?:221)?[0-9]{9,12}$/', preg_replace('/[\s.\-()]/', '', $value) ?? '');
    }

    /** @param array<int,string> $values */
    private function findPhone(array $values): string
    {
        foreach ($values as $value) {
            if ($this->looksLikePhone((string)$value)) {
                return trim((string)$value);
            }
        }
        return '';
    }

    /** @param array<int,string> $parts */
    private function fingerprint(array $parts): string
    {
        return hash('sha256', implode('|', array_map(fn($part) => $this->normalize((string)$part), $parts)));
    }

    private function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    /** @return array<int,array{id:int,nom:string,prix:float}> */
    private function services(): array
    {
        if ($this->services === null) {
            $this->services = [];
            foreach ($this->pdo->query("SELECT id, nom_service, prix_service FROM service WHERE deleted_at IS NULL") as $row) {
                $this->services[] = [
                    'id' => (int)$row['id'],
                    'nom' => (string)$row['nom_service'],
                    'prix' => (float)$row['prix_service'],
                ];
            }
        }
        return $this->services;
    }

    private function resolveServiceId(string $name): ?int
    {
        if ($name === '') {
            return null;
        }
        $normalized = $this->normalize($name);
        foreach ($this->services() as $service) {
            $candidate = $this->normalize($service['nom']);
            if ($candidate === $normalized || strpos($candidate, $normalized) !== false || strpos($normalized, $candidate) !== false) {
                return $service['id'];
            }
        }
        return null;
    }

    private function servicePrice(int $id): float
    {
        foreach ($this->services() as $service) {
            if ($service['id'] === $id) {
                return $service['prix'];
            }
        }
        return 0.0;
    }
}
