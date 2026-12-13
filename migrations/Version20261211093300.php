<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261211093300 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the equipment and equipment_unit tables';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE equipment (id UUID NOT NULL, name VARCHAR(255) NOT NULL, inventory_entry_date DATE NOT NULL, manufacturing_year VARCHAR(4) DEFAULT NULL, notes TEXT DEFAULT NULL, location VARCHAR(255) DEFAULT NULL, internal_reference VARCHAR(100) DEFAULT NULL, purchase_value INT DEFAULT NULL, state VARCHAR(16) DEFAULT NULL, quantity INT DEFAULT NULL, serial_number VARCHAR(100) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, association_id UUID NOT NULL, category_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_D338D583EFB9C8A5 ON equipment (association_id)');
        $this->addSql('CREATE INDEX IDX_D338D58312469DE2 ON equipment (category_id)');
        $this->addSql('CREATE TABLE equipment_unit (id UUID NOT NULL, label VARCHAR(50) NOT NULL, state VARCHAR(16) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, equipment_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX equipment_unit_label ON equipment_unit (equipment_id, label)');
        $this->addSql('CREATE INDEX IDX_E63FDD55517FE9FE ON equipment_unit (equipment_id)');
        $this->addSql('ALTER TABLE equipment ADD CONSTRAINT FK_D338D583EFB9C8A5 FOREIGN KEY (association_id) REFERENCES association (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE equipment ADD CONSTRAINT FK_D338D58312469DE2 FOREIGN KEY (category_id) REFERENCES category (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE equipment_unit ADD CONSTRAINT FK_E63FDD55517FE9FE FOREIGN KEY (equipment_id) REFERENCES equipment (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE equipment DROP CONSTRAINT FK_D338D583EFB9C8A5');
        $this->addSql('ALTER TABLE equipment DROP CONSTRAINT FK_D338D58312469DE2');
        $this->addSql('ALTER TABLE equipment_unit DROP CONSTRAINT FK_E63FDD55517FE9FE');
        $this->addSql('DROP TABLE equipment');
        $this->addSql('DROP TABLE equipment_unit');
    }
}
