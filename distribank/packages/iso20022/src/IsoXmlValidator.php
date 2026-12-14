<?php

declare(strict_types=1);

namespace DistriBank\Iso20022;

use DistriBank\Iso20022\Exceptions\InvalidIsoMessageException;
use DOMDocument;

/** Única responsabilidad: validar XML contra los XSD y cargarlo sin entidades externas (XXE). */
class IsoXmlValidator
{
    public const MAX_BYTES = 65536;

    public const PACS_008 = 'pacs.008.001.14';
    public const PACS_002 = 'pacs.002.001.16';

    public function validate(string $xml, string $schema): DOMDocument
    {
        $dom = $this->load($xml);

        $path = dirname(__DIR__)."/resources/xsd/{$schema}.xsd";
        if (! is_file($path)) {
            throw new InvalidIsoMessageException("Esquema desconocido: {$schema}");
        }

        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            $valid = $dom->schemaValidate($path);
            $errors = array_map(
                static fn (\LibXMLError $e): string => trim($e->message).' (línea '.$e->line.')',
                libxml_get_errors(),
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if (! $valid) {
            throw new InvalidIsoMessageException("XML incumple {$schema}: ".($errors[0] ?? 'error desconocido'), $errors);
        }

        return $dom;
    }

    /** Carga el XML aplicando el límite de tamaño y rechazando DOCTYPE/ENTITY. */
    public function load(string $xml): DOMDocument
    {
        if ($xml === '' || strlen($xml) > self::MAX_BYTES) {
            throw new InvalidIsoMessageException('XML vacío o mayor a 64 KB.');
        }
        if (preg_match('/<!\s*(DOCTYPE|ENTITY)/i', $xml) === 1) {
            throw new InvalidIsoMessageException('XML con DOCTYPE o entidades no permitido.');
        }

        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            $dom = new DOMDocument();
            // Sin LIBXML_NOENT ni carga de DTD: las entidades externas nunca se resuelven.
            $ok = $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOBLANKS);
            $errors = array_map(static fn (\LibXMLError $e): string => trim($e->message), libxml_get_errors());
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if (! $ok) {
            throw new InvalidIsoMessageException('XML mal formado: '.($errors[0] ?? ''), $errors);
        }

        return $dom;
    }
}
