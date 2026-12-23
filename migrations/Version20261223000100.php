<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Seed the default incident categories.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("INSERT INTO categories (name, description) VALUES ('Network', 'Network and perimeter security events'), ('Identity', 'Authentication and account security events'), ('Endpoint', 'Workstation and server security events'), ('Email', 'Email and collaboration security events'), ('Other', 'Other security incidents')");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM categories WHERE name IN ('Network', 'Identity', 'Endpoint', 'Email', 'Other') AND NOT EXISTS (SELECT 1 FROM incidents WHERE incidents.category_id = categories.id)");
    }
}
