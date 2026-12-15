<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261215125144 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the custom attributes of the categories and their values on the equipment and the units';
    }

    public function up(Schema $schema): void
    {
        // The defaults fill the existing rows, then go away: the mapping has none.
        $this->addSql("ALTER TABLE category ADD attributes JSONB DEFAULT '[]' NOT NULL");
        $this->addSql("ALTER TABLE equipment ADD attribute_values JSONB DEFAULT '{}' NOT NULL");
        $this->addSql("ALTER TABLE equipment_unit ADD attribute_values JSONB DEFAULT '{}' NOT NULL");
        $this->addSql('ALTER TABLE category ALTER attributes DROP DEFAULT');
        $this->addSql('ALTER TABLE equipment ALTER attribute_values DROP DEFAULT');
        $this->addSql('ALTER TABLE equipment_unit ALTER attribute_values DROP DEFAULT');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE category DROP attributes');
        $this->addSql('ALTER TABLE equipment DROP attribute_values');
        $this->addSql('ALTER TABLE equipment_unit DROP attribute_values');
    }
}
