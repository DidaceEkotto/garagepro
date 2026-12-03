<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackupService;
use Illuminate\Console\Command;

class BackupDatabaseCommand extends Command
{
    protected $signature = 'mboacar:backup-db {--keep=14 : Nombre de jours de rétention des sauvegardes locales}';

    protected $description = 'Crée une sauvegarde compressée (.sql.gz) de la base de données hors webroot avec rotation automatique';

    public function handle(DatabaseBackupService $backupService): int
    {
        $keep = max(1, (int) $this->option('keep'));
        $result = $backupService->saveRotatedBackup($keep);

        $kb = number_format($result['size_bytes'] / 1024, 1, ',', ' ');
        $this->info("Sauvegarde créée : storage/app/private/{$result['path']} ({$kb} Ko). Anciennes archives supprimées : {$result['pruned']}.");

        return self::SUCCESS;
    }
}
