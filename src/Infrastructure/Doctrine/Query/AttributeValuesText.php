<?php
declare(strict_types=1);

namespace App\Infrastructure\Doctrine\Query;

use Doctrine\ORM\Query\AST\Functions\FunctionNode;
use Doctrine\ORM\Query\AST\Node;
use Doctrine\ORM\Query\Parser;
use Doctrine\ORM\Query\SqlWalker;
use Doctrine\ORM\Query\TokenType;

/**
 * ATTRIBUTE_VALUES_TEXT(e.attributeValues): the values of a jsonb object of attribute values as one text, without the
 * attribute ids that are its keys, such as '["Mercury", 25]' (ADR 0027). The search of the equipment list matches it
 * with LIKE. PostgreSQL only.
 */
final class AttributeValuesText extends FunctionNode
{
    public const string NAME = 'ATTRIBUTE_VALUES_TEXT';

    public Node $field;

    public function getSql(SqlWalker $sqlWalker): string
    {
        return \sprintf("jsonb_path_query_array(%s, '$.*')::text", $this->field->dispatch($sqlWalker));
    }

    public function parse(Parser $parser): void
    {
        $parser->match(TokenType::T_IDENTIFIER);
        $parser->match(TokenType::T_OPEN_PARENTHESIS);
        $this->field = $parser->StateFieldPathExpression();
        $parser->match(TokenType::T_CLOSE_PARENTHESIS);
    }
}
