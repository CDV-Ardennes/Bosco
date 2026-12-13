<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261213231055 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the defect_report table';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE defect_report (id UUID NOT NULL, status VARCHAR(16) NOT NULL, title VARCHAR(150) NOT NULL, description TEXT NOT NULL, photo_path VARCHAR(255) DEFAULT NULL, reporter_first_name VARCHAR(100) NOT NULL, reporter_last_name VARCHAR(100) NOT NULL, reporter_email VARCHAR(180) NOT NULL, reporter_phone VARCHAR(30) DEFAULT NULL, processed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, association_id UUID NOT NULL, equipment_id UUID NOT NULL, equipment_unit_id UUID DEFAULT NULL, processed_by_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_13E4136FEFB9C8A5 ON defect_report (association_id)');
        $this->addSql('CREATE INDEX IDX_13E4136F517FE9FE ON defect_report (equipment_id)');
        $this->addSql('CREATE INDEX IDX_13E4136F8EC6BFE2 ON defect_report (equipment_unit_id)');
        $this->addSql('CREATE INDEX IDX_13E4136F2FFD4FD3 ON defect_report (processed_by_id)');
        $this->addSql('ALTER TABLE defect_report ADD CONSTRAINT FK_13E4136FEFB9C8A5 FOREIGN KEY (association_id) REFERENCES association (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE defect_report ADD CONSTRAINT FK_13E4136F517FE9FE FOREIGN KEY (equipment_id) REFERENCES equipment (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE defect_report ADD CONSTRAINT FK_13E4136F8EC6BFE2 FOREIGN KEY (equipment_unit_id) REFERENCES equipment_unit (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE defect_report ADD CONSTRAINT FK_13E4136F2FFD4FD3 FOREIGN KEY (processed_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE defect_report DROP CONSTRAINT FK_13E4136FEFB9C8A5');
        $this->addSql('ALTER TABLE defect_report DROP CONSTRAINT FK_13E4136F517FE9FE');
        $this->addSql('ALTER TABLE defect_report DROP CONSTRAINT FK_13E4136F8EC6BFE2');
        $this->addSql('ALTER TABLE defect_report DROP CONSTRAINT FK_13E4136F2FFD4FD3');
        $this->addSql('DROP TABLE defect_report');
    }
}
