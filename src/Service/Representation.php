<?php
declare(strict_types=1);

namespace App\Service;

use Symfony\Component\Yaml\Yaml;

// Turn each request format into the same PHP structure before validation.
final class Representation
{
    public const TYPES = ['application/json', 'application/xml', 'application/yaml'];

    public static function decode(string $body, string $type): \stdClass
    {
        // The controller also checks the size while reading the request.
        if (strlen($body) > 65536) {
            throw new \LengthException('Request body is too large.');
        }
        try {
            $value = match ($type) {
                'application/json' => json_decode($body, false, 32, JSON_THROW_ON_ERROR),
                'application/yaml' => Yaml::parse($body,
                    Yaml::PARSE_OBJECT_FOR_MAP | Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE |
                    Yaml::PARSE_EXCEPTION_ON_ALIAS, 32),
                'application/xml' => self::readXml($body),
                default => throw new \InvalidArgumentException('Unsupported media type.'),
            };
        } catch (\Throwable $error) {
            throw new \InvalidArgumentException('Malformed request body.', 0, $error);
        }
        if (!$value instanceof \stdClass) {
            throw new \InvalidArgumentException('The request body must be an object.');
        }
        return $value;
    }

    private static function readXml(string $body): mixed
    {
        // Our XML only needs the submitted fields. Block external files and entity definitions.
        if (preg_match('/<!DOCTYPE|<!ENTITY/i', $body)) {
            throw new \InvalidArgumentException('XML declarations are not allowed.');
        }
        $previous = libxml_use_internal_errors(true);
        try {
            $xml = simplexml_load_string($body, \SimpleXMLElement::class, LIBXML_NONET);
            if ($xml === false || $xml->getName() !== 'request') {
                throw new \InvalidArgumentException('Use a request root element.');
            }
            return self::readNode($xml, 0);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private static function readNode(\SimpleXMLElement $node, int $depth): mixed
    {
        if ($depth > 32 || $node->getDocNamespaces(true) !== []) {
            throw new \InvalidArgumentException('Invalid XML structure.');
        }
        $type = (string) $node['type'];
        if (count($node->attributes()) !== 1) {
            throw new \InvalidArgumentException('Each XML element needs only a type attribute.');
        }
        if ($type === 'object' || $type === 'array') {
            if (trim((string) $node) !== '') {
                throw new \InvalidArgumentException('Containers cannot contain text.');
            }
            $value = $type === 'object' ? new \stdClass() : [];
            foreach ($node->children() as $name => $child) {
                if ($type === 'array') {
                    if ($name !== 'item') {
                        throw new \InvalidArgumentException('Array children must be item elements.');
                    }
                    $value[] = self::readNode($child, $depth + 1);
                } else {
                    if (property_exists($value, $name)) {
                        throw new \InvalidArgumentException('Duplicate XML field.');
                    }
                    $value->{$name} = self::readNode($child, $depth + 1);
                }
            }
            return $value;
        }
        if (count($node->children()) !== 0) {
            throw new \InvalidArgumentException('Scalar elements cannot contain children.');
        }
        $text = (string) $node;
        return match (true) {
            $type === 'string' => $text,
            $type === 'boolean' && in_array($text, ['true', 'false'], true) => $text === 'true',
            $type === 'null' && $text === '' => null,
            $type === 'integer' && preg_match('/^-?(0|[1-9][0-9]*)$/D', $text) &&
                filter_var($text, FILTER_VALIDATE_INT) !== false => (int) $text,
            $type === 'number' && is_numeric($text) && is_finite((float) $text) => (float) $text,
            default => throw new \InvalidArgumentException('Invalid XML scalar type or value.'),
        };
    }
}
