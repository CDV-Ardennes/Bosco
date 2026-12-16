<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261216072816 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Give each equipment a short code, unique across all associations (ADR 0029)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE equipment ADD short_code CHAR(6) DEFAULT NULL');
        // The existing equipment gets a random code of the Crockford base32 alphabet, like ShortCode::generate(). A code
        // that another equipment already has is drawn again.
        $this->addSql(<<<'SQL'
            DO $$
            DECLARE
                equipment_id UUID;
                code CHAR(6);
            BEGIN
                FOR equipment_id IN SELECT id FROM equipment LOOP
                    LOOP
                        SELECT string_agg(substr('0123456789ABCDEFGHJKMNPQRSTVWXYZ', 1 + floor(random() * 32)::int, 1), '')
                        INTO code
                        FROM generate_series(1, 6);
                        EXIT WHEN NOT EXISTS (SELECT 1 FROM equipment WHERE short_code = code);
                    END LOOP;
                    UPDATE equipment SET short_code = code WHERE id = equipment_id;
                END LOOP;
            END
            $$
            SQL);
        $this->addSql('ALTER TABLE equipment ALTER short_code SET NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX equipment_short_code ON equipment (short_code)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX equipment_short_code');
        $this->addSql('ALTER TABLE equipment DROP short_code');
    }
}
