<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215081652 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the notes of equipment_unit, and the CSV file of conversation_message';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE conversation_message ADD file_path VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE conversation_message ADD file_name VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE equipment_unit ADD notes TEXT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE conversation_message DROP file_path');
        $this->addSql('ALTER TABLE conversation_message DROP file_name');
        $this->addSql('ALTER TABLE equipment_unit DROP notes');
    }
}
