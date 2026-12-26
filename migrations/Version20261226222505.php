<?php
declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226222505 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Turn the free-text locations of the equipment into a list of storage locations per association';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE storage_location (id UUID NOT NULL, name VARCHAR(255) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, association_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_FD55B58CEFB9C8A5 ON storage_location (association_id)');
        $this->addSql('ALTER TABLE storage_location ADD CONSTRAINT FK_FD55B58CEFB9C8A5 FOREIGN KEY (association_id) REFERENCES association (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE equipment ADD storage_location_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE equipment ADD location_detail VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE equipment ADD CONSTRAINT FK_D338D583CDDD8AF FOREIGN KEY (storage_location_id) REFERENCES storage_location (id) NOT DEFERRABLE');
        $this->addSql('CREATE INDEX IDX_D338D583CDDD8AF ON equipment (storage_location_id)');
        $this->addSql('ALTER TABLE equipment_unit ADD storage_location_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE equipment_unit ADD location_detail VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE equipment_unit ADD CONSTRAINT FK_E63FDD55CDDD8AF FOREIGN KEY (storage_location_id) REFERENCES storage_location (id) NOT DEFERRABLE');
        $this->addSql('CREATE INDEX IDX_E63FDD55CDDD8AF ON equipment_unit (storage_location_id)');

        // The texts that differ only by case or by outer spaces become one location, with the most used spelling.
        $this->addSql(<<<'SQL'
            INSERT INTO storage_location (id, association_id, name, created_at, updated_at)
            SELECT gen_random_uuid(), spelling.association_id, spelling.name, NOW(), NOW()
            FROM (
                SELECT DISTINCT ON (association_id, LOWER(BTRIM(location))) association_id, BTRIM(location) AS name
                FROM equipment
                WHERE BTRIM(location) <> ''
                GROUP BY association_id, BTRIM(location)
                ORDER BY association_id, LOWER(BTRIM(location)), COUNT(*) DESC, BTRIM(location)
            ) spelling
            SQL);
        $this->addSql(<<<'SQL'
            UPDATE equipment
            SET storage_location_id = storage_location.id
            FROM storage_location
            WHERE storage_location.association_id = equipment.association_id
                AND LOWER(storage_location.name) = LOWER(BTRIM(equipment.location))
            SQL);
        $this->addSql('ALTER TABLE equipment DROP location');
    }

    /**
     * The details, the locations of the units and the empty locations are lost.
     */
    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE equipment ADD location VARCHAR(255) DEFAULT NULL');
        $this->addSql('UPDATE equipment SET location = storage_location.name FROM storage_location WHERE storage_location.id = equipment.storage_location_id');
        $this->addSql('ALTER TABLE equipment DROP CONSTRAINT FK_D338D583CDDD8AF');
        $this->addSql('DROP INDEX IDX_D338D583CDDD8AF');
        $this->addSql('ALTER TABLE equipment DROP storage_location_id');
        $this->addSql('ALTER TABLE equipment DROP location_detail');
        $this->addSql('ALTER TABLE equipment_unit DROP CONSTRAINT FK_E63FDD55CDDD8AF');
        $this->addSql('DROP INDEX IDX_E63FDD55CDDD8AF');
        $this->addSql('ALTER TABLE equipment_unit DROP storage_location_id');
        $this->addSql('ALTER TABLE equipment_unit DROP location_detail');
        $this->addSql('DROP TABLE storage_location');
    }
}
