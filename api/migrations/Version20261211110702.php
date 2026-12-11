<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * Ticket 4A : heure et auteur du premier scan valide d'un billet.
 *
 * Écrite avec l'API Schema plutôt qu'en SQL brut : Doctrine génère le SQL de la plateforme
 * (TIMESTAMP(0) WITHOUT TIME ZONE sur PostgreSQL, DATETIME sur SQLite), la migration passe donc partout.
 */
final class Version20261211110702 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ticket 4A : heure et auteur du premier scan valide d\'un billet (contrôle à l\'entrée)';
    }

    public function up(Schema $schema): void
    {
        $ticket = $schema->getTable('ticket');
        $ticket->addColumn('used_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
        $ticket->addColumn('used_by', Types::STRING, ['length' => 180, 'notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $ticket = $schema->getTable('ticket');
        $ticket->dropColumn('used_at');
        $ticket->dropColumn('used_by');
    }
}
