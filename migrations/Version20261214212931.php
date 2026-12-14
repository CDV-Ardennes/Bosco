<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214212931 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Rename the purchase value of equipment to price_at_arrival, and add the yearly decrease, the estimated replacement price and the price at arrival of the units';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE equipment ADD yearly_decrease NUMERIC(5, 2) DEFAULT NULL');
        $this->addSql('ALTER TABLE equipment ADD estimated_replacement_price INT DEFAULT NULL');
        $this->addSql('ALTER TABLE equipment RENAME COLUMN purchase_value TO price_at_arrival');
        $this->addSql('ALTER TABLE equipment_unit ADD price_at_arrival INT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE equipment RENAME COLUMN price_at_arrival TO purchase_value');
        $this->addSql('ALTER TABLE equipment DROP yearly_decrease');
        $this->addSql('ALTER TABLE equipment DROP estimated_replacement_price');
        $this->addSql('ALTER TABLE equipment_unit DROP price_at_arrival');
    }
}
