<?php

declare(strict_types=1);

namespace HiTechCloud\BillManager\Xml;

use HiTechCloud\BillManager\Exception\ModuleError;
use SimpleXMLElement;

/** XML documents exchanged with BILLmanager. */
final class Xml
{
    public const EMPTY_DOC = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<doc/>\n";

    public static function doc(): SimpleXMLElement
    {
        return new SimpleXMLElement(self::EMPTY_DOC);
    }

    public static function ok(): string
    {
        $doc = self::doc();
        $doc->addChild('ok');

        return (string) $doc->asXML();
    }

    /**
     * Answer to --command features.
     *
     * @param list<string> $itemtypes
     * @param array<string, bool> $params name => crypted
     * @param list<string> $features
     */
    public static function features(array $itemtypes, array $params, array $features): string
    {
        $doc = self::doc();
        $types = $doc->addChild('itemtypes');
        foreach ($itemtypes as $type) {
            $types->addChild('itemtype')->addAttribute('name', $type);
        }
        $p = $doc->addChild('params');
        foreach ($params as $name => $crypted) {
            $node = $p->addChild('param');
            $node->addAttribute('name', $name);
            if ($crypted) {
                $node->addAttribute('crypted', 'yes');
            }
        }
        $f = $doc->addChild('features');
        foreach ($features as $feature) {
            $f->addChild('feature')->addAttribute('name', $feature);
        }

        return (string) $doc->asXML();
    }

    public static function error(ModuleError $e): string
    {
        $doc = self::doc();
        $error = $doc->addChild('error');
        $error->addAttribute('type', $e->type);
        if ($e->object !== '') {
            $error->addAttribute('object', $e->object);
            $param = $error->addChild('param', self::text($e->object));
            $param->addAttribute('name', 'object');
            $param->addAttribute('type', 'msg');
            $param->addAttribute('msg', $e->object);
        }
        $value = $error->addChild('param', self::text($e->getMessage()));
        $value->addAttribute('name', 'value');
        $error->addChild('msg', self::text($e->getMessage()));

        return (string) $doc->asXML();
    }

    /**
     * Adds a select list (slist) to a form document received on stdin (tune_connection).
     *
     * @param array<string, string> $options key => label
     */
    public static function addSlist(SimpleXMLElement $doc, string $name, array $options): void
    {
        $slist = $doc->addChild('slist');
        $slist->addAttribute('name', $name);
        foreach ($options as $key => $label) {
            $slist->addChild('msg', self::text($label))->addAttribute('key', (string) $key);
        }
    }

    public static function parse(string $xml): SimpleXMLElement
    {
        $xml = trim($xml);
        if ($xml === '') {
            return self::doc();
        }
        $prev = libxml_use_internal_errors(true);
        try {
            $doc = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET);
        } finally {
            libxml_use_internal_errors($prev);
        }
        if ($doc === false) {
            throw new ModuleError('hitechcloud_xml', 'BILLmanager sent an XML document that cannot be parsed.');
        }

        return $doc;
    }

    /**
     * Flattens <doc><processingmodule><a>1</a></processingmodule></doc> or <doc><a>1</a></doc> to [a => 1].
     *
     * @return array<string, string>
     */
    public static function connectionParams(SimpleXMLElement $doc): array
    {
        $root = isset($doc->processingmodule) ? $doc->processingmodule : $doc;
        $out = [];
        foreach ($root->children() as $child) {
            if ($child->count() === 0) {
                $out[$child->getName()] = trim((string) $child);
            }
        }

        return $out;
    }

    private static function text(string $s): string
    {
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
