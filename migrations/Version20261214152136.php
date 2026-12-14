<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261214152136 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the conversation, conversation_message and chat_usage tables, and add the chatbot quota to association';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE chat_usage (id UUID NOT NULL, model VARCHAR(100) NOT NULL, input_tokens INT NOT NULL, output_tokens INT NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, association_id UUID NOT NULL, user_id UUID DEFAULT NULL, conversation_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_D196B3EBEFB9C8A5 ON chat_usage (association_id)');
        $this->addSql('CREATE INDEX IDX_D196B3EBA76ED395 ON chat_usage (user_id)');
        $this->addSql('CREATE INDEX IDX_D196B3EB9AC0396 ON chat_usage (conversation_id)');
        $this->addSql('CREATE TABLE conversation (id UUID NOT NULL, title VARCHAR(100) NOT NULL, answering BOOLEAN NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, association_id UUID NOT NULL, user_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_8A8E26E9EFB9C8A5 ON conversation (association_id)');
        $this->addSql('CREATE INDEX IDX_8A8E26E9A76ED395 ON conversation (user_id)');
        $this->addSql('CREATE TABLE conversation_message (id UUID NOT NULL, role VARCHAR(16) NOT NULL, content TEXT NOT NULL, tool_calls JSONB DEFAULT NULL, tool_call_id VARCHAR(255) DEFAULT NULL, tool_name VARCHAR(100) DEFAULT NULL, tool_arguments JSONB DEFAULT NULL, action_status VARCHAR(16) DEFAULT NULL, photo_path VARCHAR(255) DEFAULT NULL, input_tokens INT DEFAULT NULL, output_tokens INT DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, conversation_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_2DEB3E759AC0396 ON conversation_message (conversation_id)');
        $this->addSql('ALTER TABLE chat_usage ADD CONSTRAINT FK_D196B3EBEFB9C8A5 FOREIGN KEY (association_id) REFERENCES association (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE chat_usage ADD CONSTRAINT FK_D196B3EBA76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE chat_usage ADD CONSTRAINT FK_D196B3EB9AC0396 FOREIGN KEY (conversation_id) REFERENCES conversation (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE conversation ADD CONSTRAINT FK_8A8E26E9EFB9C8A5 FOREIGN KEY (association_id) REFERENCES association (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE conversation ADD CONSTRAINT FK_8A8E26E9A76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE conversation_message ADD CONSTRAINT FK_2DEB3E759AC0396 FOREIGN KEY (conversation_id) REFERENCES conversation (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE association ADD chat_token_quota INT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE chat_usage DROP CONSTRAINT FK_D196B3EBEFB9C8A5');
        $this->addSql('ALTER TABLE chat_usage DROP CONSTRAINT FK_D196B3EBA76ED395');
        $this->addSql('ALTER TABLE chat_usage DROP CONSTRAINT FK_D196B3EB9AC0396');
        $this->addSql('ALTER TABLE conversation DROP CONSTRAINT FK_8A8E26E9EFB9C8A5');
        $this->addSql('ALTER TABLE conversation DROP CONSTRAINT FK_8A8E26E9A76ED395');
        $this->addSql('ALTER TABLE conversation_message DROP CONSTRAINT FK_2DEB3E759AC0396');
        $this->addSql('DROP TABLE chat_usage');
        $this->addSql('DROP TABLE conversation');
        $this->addSql('DROP TABLE conversation_message');
        $this->addSql('ALTER TABLE association DROP chat_token_quota');
    }
}
