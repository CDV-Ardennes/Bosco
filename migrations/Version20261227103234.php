<?php
declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227103234 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the usage guide of an equipment and the table of its text';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE usage_guide_text (id UUID NOT NULL, guide_path VARCHAR(255) NOT NULL, content TEXT DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, association_id UUID NOT NULL, equipment_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX usage_guide_text_guide_path ON usage_guide_text (guide_path)');
        $this->addSql('CREATE INDEX IDX_A6A7E1F1EFB9C8A5 ON usage_guide_text (association_id)');
        $this->addSql('CREATE INDEX IDX_A6A7E1F1517FE9FE ON usage_guide_text (equipment_id)');
        $this->addSql('ALTER TABLE usage_guide_text ADD CONSTRAINT FK_A6A7E1F1EFB9C8A5 FOREIGN KEY (association_id) REFERENCES association (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE usage_guide_text ADD CONSTRAINT FK_A6A7E1F1517FE9FE FOREIGN KEY (equipment_id) REFERENCES equipment (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE equipment ADD usage_guide_path VARCHAR(255) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE usage_guide_text DROP CONSTRAINT FK_A6A7E1F1EFB9C8A5');
        $this->addSql('ALTER TABLE usage_guide_text DROP CONSTRAINT FK_A6A7E1F1517FE9FE');
        $this->addSql('DROP TABLE usage_guide_text');
        $this->addSql('ALTER TABLE equipment DROP usage_guide_path');
    }
}
