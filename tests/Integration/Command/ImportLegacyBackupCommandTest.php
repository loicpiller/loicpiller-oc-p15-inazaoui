<?php

namespace App\Tests\Integration\Command;

use App\Command\ImportLegacyBackupCommand;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The import needs an empty database. PostgreSQL runs DDL in transactions: each test
 * runs in a transaction, and the rollback restores the schema and the test fixtures.
 */
class ImportLegacyBackupCommandTest extends KernelTestCase
{
    private Connection $connection;
    private Filesystem $filesystem;
    private string $directory;
    private CommandTester $tester;

    protected function setUp(): void
    {
        $this->connection = static::getContainer()->get(Connection::class);
        $this->filesystem = new Filesystem();
        $this->directory = sys_get_temp_dir().'/legacy-import-'.bin2hex(random_bytes(4));

        $this->filesystem->dumpFile("$this->directory/backup/user.sql", <<<'SQL'
            INSERT INTO public."user" (id, admin, name, email, description) VALUES (1, true, 'Ina Zaoui', 'ina@zaoui.com', NULL);
            INSERT INTO public."user" (id, admin, name, email, description) VALUES (5, false, 'Legacy guest', 'legacy@example.com', 'Photographe');
            SQL);
        $this->filesystem->dumpFile("$this->directory/backup/album.sql", "INSERT INTO public.album (id, name) VALUES (1, 'Album 1');\n");
        $this->dumpMedias('uploads/0001.jpg', 'uploads/0002.jpg');
        $this->filesystem->dumpFile("$this->directory/backup/public/uploads/0001.jpg", 'image');

        $command = new ImportLegacyBackupCommand($this->connection, $this->filesystem, "$this->directory/project");
        $command->setApplication(new Application(static::$kernel));
        $this->tester = new CommandTester($command);

        $this->connection->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->connection->rollBack();
        $this->filesystem->remove($this->directory);

        parent::tearDown();
    }

    public function testBackupIsImported(): void
    {
        $this->emptyDatabase();

        self::assertSame(Command::SUCCESS, $this->import());

        self::assertSame(['Ina Zaoui', 'Legacy guest'], $this->connection->fetchFirstColumn('SELECT name FROM "user" ORDER BY id'));
        self::assertSame(['Album 1'], $this->connection->fetchFirstColumn('SELECT name FROM album'));
        self::assertSame(['Photo 1', 'Photo 2'], $this->connection->fetchFirstColumn('SELECT title FROM media ORDER BY id'));
        self::assertSame(6, $this->connection->fetchOne("SELECT nextval('user_id_seq')"));
        self::assertFileEquals("$this->directory/backup/public/uploads/0001.jpg", "$this->directory/project/public/uploads/0001.jpg");
    }

    public function testImportedUsersGetTheCurrentSchema(): void
    {
        $this->emptyDatabase();

        $this->import();

        $users = $this->connection->fetchAllAssociativeIndexed('SELECT email, password, blocked FROM "user"');
        self::assertTrue(password_verify('password', $users['ina@zaoui.com']['password']));
        self::assertNull($users['legacy@example.com']['password']);
        self::assertFalse($users['legacy@example.com']['blocked']);
    }

    public function testMissingImageIsReported(): void
    {
        $this->emptyDatabase();

        self::assertSame(Command::SUCCESS, $this->import());

        self::assertStringContainsString('1 image(s) missing from the backup', $this->tester->getDisplay());
        self::assertStringContainsString('uploads/0002.jpg', $this->tester->getDisplay());
    }

    public function testMissingDumpIsRejected(): void
    {
        $this->filesystem->remove("$this->directory/backup/media.sql");

        self::assertSame(Command::FAILURE, $this->import());
        self::assertStringContainsString('File not found', $this->tester->getDisplay());
    }

    public function testDatabaseWithDataIsNotChanged(): void
    {
        $count = $this->connection->fetchOne('SELECT COUNT(*) FROM "user"');

        self::assertSame(Command::FAILURE, $this->import());

        self::assertStringContainsString('already contains data', $this->tester->getDisplay());
        self::assertSame($count, $this->connection->fetchOne('SELECT COUNT(*) FROM "user"'));
    }

    public function testUnexpectedStatementRollsBackTheData(): void
    {
        $this->emptyDatabase();
        $this->filesystem->dumpFile("$this->directory/backup/album.sql", "DROP TABLE media;\n");

        $this->assertImportThrows('album.sql, line 1: unexpected statement.');
    }

    public function testPathOutsideUploadsRollsBackTheData(): void
    {
        $this->emptyDatabase();
        $this->dumpMedias('uploads/../../.env');

        $this->assertImportThrows('Invalid media path: uploads/../../.env');
    }

    private function assertImportThrows(string $message): void
    {
        try {
            $this->import();
            self::fail('The import must throw an exception.');
        } catch (\UnexpectedValueException $exception) {
            self::assertSame($message, $exception->getMessage());
        }

        self::assertSame(0, $this->connection->fetchOne('SELECT COUNT(*) FROM "user"'));
    }

    private function import(): int
    {
        return $this->tester->execute(['directory' => "$this->directory/backup"]);
    }

    private function emptyDatabase(): void
    {
        $this->connection->executeStatement('DROP SCHEMA public CASCADE');
        $this->connection->executeStatement('CREATE SCHEMA public');
    }

    private function dumpMedias(string ...$paths): void
    {
        $lines = '';
        foreach ($paths as $index => $path) {
            $id = $index + 1;
            $lines .= "INSERT INTO public.media (id, user_id, path, title, album_id) VALUES ($id, 5, '$path', 'Photo $id', 1);\n";
        }
        $this->filesystem->dumpFile("$this->directory/backup/media.sql", $lines);
    }
}
