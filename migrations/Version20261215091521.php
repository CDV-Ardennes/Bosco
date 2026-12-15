<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215091521 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the maintenance and maintenance_operation tables';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE maintenance (id UUID NOT NULL, date DATE NOT NULL, performer_name VARCHAR(100) DEFAULT NULL, comment TEXT DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, association_id UUID NOT NULL, equipment_id UUID NOT NULL, equipment_unit_id UUID DEFAULT NULL, performer_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX maintenance_association_date ON maintenance (association_id, date)');
        $this->addSql('CREATE INDEX IDX_2F84F8E9EFB9C8A5 ON maintenance (association_id)');
        $this->addSql('CREATE INDEX IDX_2F84F8E9517FE9FE ON maintenance (equipment_id)');
        $this->addSql('CREATE INDEX IDX_2F84F8E98EC6BFE2 ON maintenance (equipment_unit_id)');
        $this->addSql('CREATE INDEX IDX_2F84F8E96C6B33F3 ON maintenance (performer_id)');
        $this->addSql('CREATE TABLE maintenance_operation (id UUID NOT NULL, name VARCHAR(100) NOT NULL, date DATE NOT NULL, remark TEXT DEFAULT NULL, cost INT DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, association_id UUID NOT NULL, equipment_id UUID NOT NULL, equipment_unit_id UUID DEFAULT NULL, maintenance_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX maintenance_operation_association_date ON maintenance_operation (association_id, date)');
        $this->addSql('CREATE INDEX IDX_5C40821CEFB9C8A5 ON maintenance_operation (association_id)');
        $this->addSql('CREATE INDEX IDX_5C40821C517FE9FE ON maintenance_operation (equipment_id)');
        $this->addSql('CREATE INDEX IDX_5C40821C8EC6BFE2 ON maintenance_operation (equipment_unit_id)');
        $this->addSql('CREATE INDEX IDX_5C40821CF6C202BC ON maintenance_operation (maintenance_id)');
        $this->addSql('ALTER TABLE maintenance ADD CONSTRAINT FK_2F84F8E9EFB9C8A5 FOREIGN KEY (association_id) REFERENCES association (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE maintenance ADD CONSTRAINT FK_2F84F8E9517FE9FE FOREIGN KEY (equipment_id) REFERENCES equipment (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE maintenance ADD CONSTRAINT FK_2F84F8E98EC6BFE2 FOREIGN KEY (equipment_unit_id) REFERENCES equipment_unit (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE maintenance ADD CONSTRAINT FK_2F84F8E96C6B33F3 FOREIGN KEY (performer_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE maintenance_operation ADD CONSTRAINT FK_5C40821CEFB9C8A5 FOREIGN KEY (association_id) REFERENCES association (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE maintenance_operation ADD CONSTRAINT FK_5C40821C517FE9FE FOREIGN KEY (equipment_id) REFERENCES equipment (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE maintenance_operation ADD CONSTRAINT FK_5C40821C8EC6BFE2 FOREIGN KEY (equipment_unit_id) REFERENCES equipment_unit (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE maintenance_operation ADD CONSTRAINT FK_5C40821CF6C202BC FOREIGN KEY (maintenance_id) REFERENCES maintenance (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE maintenance DROP CONSTRAINT FK_2F84F8E9EFB9C8A5');
        $this->addSql('ALTER TABLE maintenance DROP CONSTRAINT FK_2F84F8E9517FE9FE');
        $this->addSql('ALTER TABLE maintenance DROP CONSTRAINT FK_2F84F8E98EC6BFE2');
        $this->addSql('ALTER TABLE maintenance DROP CONSTRAINT FK_2F84F8E96C6B33F3');
        $this->addSql('ALTER TABLE maintenance_operation DROP CONSTRAINT FK_5C40821CEFB9C8A5');
        $this->addSql('ALTER TABLE maintenance_operation DROP CONSTRAINT FK_5C40821C517FE9FE');
        $this->addSql('ALTER TABLE maintenance_operation DROP CONSTRAINT FK_5C40821C8EC6BFE2');
        $this->addSql('ALTER TABLE maintenance_operation DROP CONSTRAINT FK_5C40821CF6C202BC');
        $this->addSql('DROP TABLE maintenance');
        $this->addSql('DROP TABLE maintenance_operation');
    }
}
