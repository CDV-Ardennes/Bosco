<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215204201 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Give each unit a short code, unique across all associations (ADR 0029)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE equipment_unit ADD short_code CHAR(6) DEFAULT NULL');
        // The existing units get a random code of the Crockford base32 alphabet, like ShortCode::generate(). A code that
        // another unit already has is drawn again.
        $this->addSql(<<<'SQL'
            DO $$
            DECLARE
                unit_id UUID;
                code CHAR(6);
            BEGIN
                FOR unit_id IN SELECT id FROM equipment_unit LOOP
                    LOOP
                        SELECT string_agg(substr('0123456789ABCDEFGHJKMNPQRSTVWXYZ', 1 + floor(random() * 32)::int, 1), '')
                        INTO code
                        FROM generate_series(1, 6);
                        EXIT WHEN NOT EXISTS (SELECT 1 FROM equipment_unit WHERE short_code = code);
                    END LOOP;
                    UPDATE equipment_unit SET short_code = code WHERE id = unit_id;
                END LOOP;
            END
            $$
            SQL);
        $this->addSql('ALTER TABLE equipment_unit ALTER short_code SET NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX equipment_unit_short_code ON equipment_unit (short_code)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX equipment_unit_short_code');
        $this->addSql('ALTER TABLE equipment_unit DROP short_code');
    }
}
