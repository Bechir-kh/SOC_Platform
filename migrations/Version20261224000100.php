<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add account activation state for administrator-managed access.';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('users')->addColumn('is_active', 'boolean', [
            'default' => true,
            'notnull' => true,
        ]);
    }

    public function down(Schema $schema): void
    {
        $schema->getTable('users')->dropColumn('is_active');
    }
}
