<?php

declare(strict_types = 1);

namespace EugeneErg\OpenApi\Components\Schemas\Abstract;

/**
 * What an XML Object maps its schema to (3.2), in place of `attribute` and `wrapped`.
 */
enum NodeType: string
{
    case Element = 'element';
    case Attribute = 'attribute';
    case Text = 'text';
    case Cdata = 'cdata';

    /** No node of its own: the schema's content goes into the parent. */
    case None = 'none';
}
