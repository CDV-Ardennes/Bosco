<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214215644 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the status comment to equipment and equipment_unit';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE equipment ADD status_comment TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE equipment_unit ADD status_comment TEXT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE equipment DROP status_comment');
        $this->addSql('ALTER TABLE equipment_unit DROP status_comment');
    }
}
