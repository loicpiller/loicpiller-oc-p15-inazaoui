<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261221173227 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the user password, and keep the password Ina had in the in-memory user provider';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE "user" ADD password VARCHAR(255) DEFAULT NULL');
        $this->addSql(
            'UPDATE "user" SET password = :password WHERE admin = true',
            ['password' => '$2y$13$7JS0ehfU8vZhB3Q8o1sPGuoQxkiPGXRGgrAizmNfI5Sgy.Dqt9xoW'],
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE "user" DROP password');
    }
}
