<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261205100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ticket 2 : prix des événements, champs de paiement Stripe, événements webhook déjà traités';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE processed_stripe_event (id VARCHAR(255) NOT NULL, type VARCHAR(100) NOT NULL, processed_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('ALTER TABLE event ADD price_cents INT DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE registration ADD stripe_session_id VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE registration ADD checkout_url TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE registration ADD payment_expires_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_registration_stripe_session ON registration (stripe_session_id)');
        // Événement de démo payant (la seed ne recrée pas les événements existants)
        $this->addSql("UPDATE event SET price_cents = 1500 WHERE title = 'Concert de l''orchestre étudiant'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE processed_stripe_event');
        $this->addSql('DROP INDEX uniq_registration_stripe_session');
        $this->addSql('ALTER TABLE registration DROP stripe_session_id');
        $this->addSql('ALTER TABLE registration DROP checkout_url');
        $this->addSql('ALTER TABLE registration DROP payment_expires_at');
        $this->addSql('ALTER TABLE event DROP price_cents');
    }
}
