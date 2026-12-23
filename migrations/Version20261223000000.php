<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the NexBloc incident-management and onboarding schema.';
    }

    public function up(Schema $schema): void
    {
        $users = $schema->createTable('users');
        $users->addColumn('id', 'integer', ['autoincrement' => true]);
        $users->addColumn('email', 'string', ['length' => 180]);
        $users->addColumn('password', 'string', ['length' => 255]);
        $users->addColumn('roles', 'json');
        $users->addColumn('first_name', 'string', ['length' => 100]);
        $users->addColumn('last_name', 'string', ['length' => 100]);
        $users->addColumn('created_at', 'datetime_immutable');
        $users->setPrimaryKey(['id']);
        $users->addUniqueIndex(['email'], 'uniq_user_email');

        $tokens = $schema->createTable('onboarding_tokens');
        $tokens->addColumn('id', 'integer', ['autoincrement' => true]);
        $tokens->addColumn('token_hash', 'string', ['length' => 64]);
        $tokens->addColumn('roles', 'json');
        $tokens->addColumn('expires_at', 'datetime_immutable');
        $tokens->addColumn('created_at', 'datetime_immutable');
        $tokens->addColumn('used_at', 'datetime_immutable', ['notnull' => false]);
        $tokens->setPrimaryKey(['id']);
        $tokens->addUniqueIndex(['token_hash'], 'uniq_onboarding_token_hash');

        $categories = $schema->createTable('categories');
        $categories->addColumn('id', 'integer', ['autoincrement' => true]);
        $categories->addColumn('name', 'string', ['length' => 80]);
        $categories->addColumn('description', 'text', ['notnull' => false]);
        $categories->setPrimaryKey(['id']);
        $categories->addUniqueIndex(['name'], 'uniq_category_name');

        $incidents = $schema->createTable('incidents');
        $incidents->addColumn('id', 'integer', ['autoincrement' => true]);
        $incidents->addColumn('title', 'string', ['length' => 180]);
        $incidents->addColumn('description', 'text');
        $incidents->addColumn('severity', 'string', ['length' => 16]);
        $incidents->addColumn('status', 'string', ['length' => 20]);
        $incidents->addColumn('detected_at', 'datetime_immutable');
        $incidents->addColumn('created_at', 'datetime_immutable');
        $incidents->addColumn('updated_at', 'datetime_immutable');
        $incidents->addColumn('resolved_at', 'datetime_immutable', ['notnull' => false]);
        $incidents->addColumn('category_id', 'integer');
        $incidents->addColumn('created_by_id', 'integer');
        $incidents->addColumn('assignee_id', 'integer', ['notnull' => false]);
        $incidents->setPrimaryKey(['id']);
        $incidents->addIndex(['status', 'created_at'], 'idx_incident_status_created');
        $incidents->addForeignKeyConstraint('categories', ['category_id'], ['id'], ['onDelete' => 'RESTRICT'], 'fk_incident_category');
        $incidents->addForeignKeyConstraint('users', ['created_by_id'], ['id'], ['onDelete' => 'RESTRICT'], 'fk_incident_created_by');
        $incidents->addForeignKeyConstraint('users', ['assignee_id'], ['id'], ['onDelete' => 'SET NULL'], 'fk_incident_assignee');

        $comments = $schema->createTable('comments');
        $comments->addColumn('id', 'integer', ['autoincrement' => true]);
        $comments->addColumn('content', 'text');
        $comments->addColumn('created_at', 'datetime_immutable');
        $comments->addColumn('incident_id', 'integer');
        $comments->addColumn('author_id', 'integer');
        $comments->setPrimaryKey(['id']);
        $comments->addForeignKeyConstraint('incidents', ['incident_id'], ['id'], ['onDelete' => 'CASCADE'], 'fk_comment_incident');
        $comments->addForeignKeyConstraint('users', ['author_id'], ['id'], ['onDelete' => 'RESTRICT'], 'fk_comment_author');

        $evidence = $schema->createTable('evidence');
        $evidence->addColumn('id', 'integer', ['autoincrement' => true]);
        $evidence->addColumn('type', 'string', ['length' => 12]);
        $evidence->addColumn('value', 'text');
        $evidence->addColumn('description', 'text', ['notnull' => false]);
        $evidence->addColumn('created_at', 'datetime_immutable');
        $evidence->addColumn('incident_id', 'integer');
        $evidence->addColumn('added_by_id', 'integer');
        $evidence->setPrimaryKey(['id']);
        $evidence->addForeignKeyConstraint('incidents', ['incident_id'], ['id'], ['onDelete' => 'CASCADE'], 'fk_evidence_incident');
        $evidence->addForeignKeyConstraint('users', ['added_by_id'], ['id'], ['onDelete' => 'RESTRICT'], 'fk_evidence_author');

        $history = $schema->createTable('incident_history');
        $history->addColumn('id', 'integer', ['autoincrement' => true]);
        $history->addColumn('action', 'string', ['length' => 60]);
        $history->addColumn('old_value', 'text', ['notnull' => false]);
        $history->addColumn('new_value', 'text', ['notnull' => false]);
        $history->addColumn('created_at', 'datetime_immutable');
        $history->addColumn('incident_id', 'integer');
        $history->addColumn('author_id', 'integer');
        $history->setPrimaryKey(['id']);
        $history->addIndex(['incident_id', 'created_at'], 'idx_incident_history_created');
        $history->addForeignKeyConstraint('incidents', ['incident_id'], ['id'], ['onDelete' => 'CASCADE'], 'fk_history_incident');
        $history->addForeignKeyConstraint('users', ['author_id'], ['id'], ['onDelete' => 'RESTRICT'], 'fk_history_author');

    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('incident_history');
        $schema->dropTable('evidence');
        $schema->dropTable('comments');
        $schema->dropTable('incidents');
        $schema->dropTable('categories');
        $schema->dropTable('onboarding_tokens');
        $schema->dropTable('users');
    }
}
