<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261213203419 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the inventory and inventory_sheet tables';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE inventory (id UUID NOT NULL, status VARCHAR(16) NOT NULL, started_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, closed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, association_id UUID NOT NULL, equipment_id UUID NOT NULL, started_by_id UUID DEFAULT NULL, closed_by_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX inventory_in_progress ON inventory (equipment_id) WHERE ((status)::text = \'in_progress\'::text)');
        $this->addSql('CREATE INDEX IDX_B12D4A36EFB9C8A5 ON inventory (association_id)');
        $this->addSql('CREATE INDEX IDX_B12D4A36517FE9FE ON inventory (equipment_id)');
        $this->addSql('CREATE INDEX IDX_B12D4A369740C9D5 ON inventory (started_by_id)');
        $this->addSql('CREATE INDEX IDX_B12D4A36E1FA7797 ON inventory (closed_by_id)');
        $this->addSql('CREATE TABLE inventory_sheet (id UUID NOT NULL, status VARCHAR(16) NOT NULL, quantity INT DEFAULT NULL, state VARCHAR(16) DEFAULT NULL, comment TEXT DEFAULT NULL, photo_path VARCHAR(255) DEFAULT NULL, validated_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, inventory_id UUID NOT NULL, equipment_unit_id UUID DEFAULT NULL, actor_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX inventory_sheet_unit ON inventory_sheet (inventory_id, equipment_unit_id)');
        $this->addSql('CREATE INDEX IDX_5BA03AE29EEA759 ON inventory_sheet (inventory_id)');
        $this->addSql('CREATE INDEX IDX_5BA03AE28EC6BFE2 ON inventory_sheet (equipment_unit_id)');
        $this->addSql('CREATE INDEX IDX_5BA03AE210DAF24A ON inventory_sheet (actor_id)');
        $this->addSql('ALTER TABLE inventory ADD CONSTRAINT FK_B12D4A36EFB9C8A5 FOREIGN KEY (association_id) REFERENCES association (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE inventory ADD CONSTRAINT FK_B12D4A36517FE9FE FOREIGN KEY (equipment_id) REFERENCES equipment (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE inventory ADD CONSTRAINT FK_B12D4A369740C9D5 FOREIGN KEY (started_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE inventory ADD CONSTRAINT FK_B12D4A36E1FA7797 FOREIGN KEY (closed_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE inventory_sheet ADD CONSTRAINT FK_5BA03AE29EEA759 FOREIGN KEY (inventory_id) REFERENCES inventory (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE inventory_sheet ADD CONSTRAINT FK_5BA03AE28EC6BFE2 FOREIGN KEY (equipment_unit_id) REFERENCES equipment_unit (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE inventory_sheet ADD CONSTRAINT FK_5BA03AE210DAF24A FOREIGN KEY (actor_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE inventory DROP CONSTRAINT FK_B12D4A36EFB9C8A5');
        $this->addSql('ALTER TABLE inventory DROP CONSTRAINT FK_B12D4A36517FE9FE');
        $this->addSql('ALTER TABLE inventory DROP CONSTRAINT FK_B12D4A369740C9D5');
        $this->addSql('ALTER TABLE inventory DROP CONSTRAINT FK_B12D4A36E1FA7797');
        $this->addSql('ALTER TABLE inventory_sheet DROP CONSTRAINT FK_5BA03AE29EEA759');
        $this->addSql('ALTER TABLE inventory_sheet DROP CONSTRAINT FK_5BA03AE28EC6BFE2');
        $this->addSql('ALTER TABLE inventory_sheet DROP CONSTRAINT FK_5BA03AE210DAF24A');
        $this->addSql('DROP TABLE inventory');
        $this->addSql('DROP TABLE inventory_sheet');
    }
}
