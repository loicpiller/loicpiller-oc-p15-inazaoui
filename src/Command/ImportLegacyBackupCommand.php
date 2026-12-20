<?php

namespace App\Command;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Name\OptionallyQualifiedName;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Filesystem;

#[AsCommand(
    name: 'app:legacy:import',
    description: 'Import the legacy backup (SQL dumps + images) into an empty database',
)]
class ImportLegacyBackupCommand extends Command
{
    /**
     * Schema version the legacy dumps were taken from.
     */
    private const BASELINE_MIGRATION = 'DoctrineMigrations\Version20261219210058';

    /**
     * Import order follows foreign keys: media references user and album.
     */
    private const DUMPS = [
        'user.sql' => '/^INSERT INTO public\."user" \(id, admin, name, email, description\) VALUES \(.+\);$/',
        'album.sql' => '/^INSERT INTO public\.album \(id, name\) VALUES \(.+\);$/',
        'media.sql' => '/^INSERT INTO public\.media \(id, user_id, path, title, album_id\) VALUES \(.+\);$/',
    ];

    private const SEQUENCES = [
        'user_id_seq' => '"user"',
        'album_id_seq' => 'album',
        'media_id_seq' => 'media',
    ];

    public function __construct(
        private Connection $connection,
        private Filesystem $filesystem,
        private string $projectDir,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('directory', InputArgument::REQUIRED, 'Extracted backup directory (user.sql, album.sql, media.sql, public/uploads/)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $directory = rtrim($input->getArgument('directory'), '/');

        foreach (array_keys(self::DUMPS) as $dump) {
            if (!is_file("$directory/$dump")) {
                $io->error("File not found: $directory/$dump");

                return Command::FAILURE;
            }
        }

        if (!$this->isDatabaseEmpty()) {
            $io->error('The database already contains data: the import requires an empty database.');

            return Command::FAILURE;
        }

        $io->section('Backup schema');
        $this->migrate(self::BASELINE_MIGRATION, $output);

        $io->section('Data');
        $paths = $this->connection->transactional(function () use ($directory, $io): array {
            foreach (self::DUMPS as $dump => $pattern) {
                $count = $this->importDump("$directory/$dump", $pattern);
                $io->writeln(sprintf('%s: %d rows', $dump, $count));
            }

            foreach (self::SEQUENCES as $sequence => $table) {
                $this->connection->executeStatement(
                    "SELECT setval('$sequence', (SELECT COALESCE(MAX(id), 0) + 1 FROM $table), false)"
                );
            }

            // Validated before commit: an invalid path rolls back the whole import.
            $paths = $this->connection->fetchFirstColumn('SELECT path FROM media ORDER BY id');
            foreach ($paths as $path) {
                if (!preg_match('#^uploads/\w[\w.-]*$#', $path)) {
                    throw new \UnexpectedValueException("Invalid media path: $path");
                }
            }

            return $paths;
        });

        $io->section('Images');
        $missing = $this->copyUploads($paths, $directory, $io);

        $io->section('Current schema');
        $this->migrate('latest', $output);

        if ($missing) {
            $io->warning(sprintf('%d image(s) missing from the backup:', count($missing)));
            $io->listing($missing);
        }
        $io->success('Backup imported.');

        return Command::SUCCESS;
    }

    private function isDatabaseEmpty(): bool
    {
        $tables = array_map(
            static fn (OptionallyQualifiedName $name): string => $name->getUnqualifiedName()->getValue(),
            $this->connection->createSchemaManager()->introspectTableNames(),
        );

        foreach (self::SEQUENCES as $table) {
            if (in_array(trim($table, '"'), $tables, true)
                && false !== $this->connection->fetchOne("SELECT 1 FROM $table LIMIT 1")) {
                return false;
            }
        }

        return true;
    }

    private function migrate(string $version, OutputInterface $output): void
    {
        $input = new ArrayInput(['version' => $version, '--allow-no-migration' => true]);
        $input->setInteractive(false);

        $this->getApplication()->find('doctrine:migrations:migrate')->run($input, $output);
    }

    private function importDump(string $file, string $pattern): int
    {
        $count = 0;

        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $number => $line) {
            if (!preg_match($pattern, $line)) {
                throw new \UnexpectedValueException(sprintf('%s, line %d: unexpected statement.', basename($file), $number + 1));
            }

            // A prepared statement holds a single command: nothing can be chained after the INSERT.
            $this->connection->prepare(substr($line, 0, -1))->executeStatement();
            ++$count;
        }

        return $count;
    }

    /**
     * @param string[] $paths
     *
     * @return string[] paths missing from the backup
     */
    private function copyUploads(array $paths, string $directory, SymfonyStyle $io): array
    {
        $missing = [];

        foreach ($io->progressIterate($paths) as $path) {
            $source = "$directory/public/$path";
            if (!is_file($source)) {
                $missing[] = $path;
                continue;
            }

            $this->filesystem->copy($source, "$this->projectDir/public/$path");
        }

        return $missing;
    }
}
