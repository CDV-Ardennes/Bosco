<?php
declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261227082212 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Record the super admin who impersonates a user in the audit log';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE audit_log ADD impersonator_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE audit_log ADD CONSTRAINT FK_F6E1C0F5D1107CFF FOREIGN KEY (impersonator_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('CREATE INDEX IDX_F6E1C0F5D1107CFF ON audit_log (impersonator_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE audit_log DROP CONSTRAINT FK_F6E1C0F5D1107CFF');
        $this->addSql('DROP INDEX IDX_F6E1C0F5D1107CFF');
        $this->addSql('ALTER TABLE audit_log DROP impersonator_id');
    }
}
