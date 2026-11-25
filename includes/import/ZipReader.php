<?php
/**
 * Lecteur ZIP minimal en PHP pur.
 *
 * L'installation ne dispose pas de l'extension PHP "zip". Cette classe lit
 * le répertoire central d'une archive ZIP et décompresse les entrées avec
 * gzinflate (déflate natif de zlib, disponible ici).
 */
final class ZipReader
{
    private string $data;
    /** @var array<string, array{method:int,compressed_size:int,local_offset:int}> */
    private array $entries = [];

    public function __construct(string $path)
    {
        $data = @file_get_contents($path);
        if ($data === false) {
            throw new RuntimeException('Impossible de lire le fichier ZIP.');
        }
        $this->data = $data;
        $this->readCentralDirectory();
    }

    public function has(string $name): bool
    {
        return isset($this->entries[$name]);
    }

    /** @return string[] */
    public function names(): array
    {
        return array_keys($this->entries);
    }

    public function get(string $name): string
    {
        if (!isset($this->entries[$name])) {
            throw new RuntimeException('Entrée ZIP introuvable : ' . $name);
        }

        $entry = $this->entries[$name];
        $offset = $entry['local_offset'];

        if (substr($this->data, $offset, 4) !== "PK\x03\x04") {
            throw new RuntimeException('En-tête ZIP local invalide pour ' . $name);
        }

        $nameLength = unpack('v', substr($this->data, $offset + 26, 2))[1];
        $extraLength = unpack('v', substr($this->data, $offset + 28, 2))[1];
        $start = $offset + 30 + $nameLength + $extraLength;
        $compressed = substr($this->data, $start, $entry['compressed_size']);

        if ($entry['method'] === 0) {
            return $compressed;
        }

        if ($entry['method'] === 8) {
            $decompressed = @gzinflate($compressed);
            if ($decompressed === false) {
                throw new RuntimeException('Décompression impossible pour ' . $name);
            }
            return $decompressed;
        }

        throw new RuntimeException('Méthode de compression ZIP non prise en charge (' . $entry['method'] . ').');
    }

    private function readCentralDirectory(): void
    {
        $eocd = strrpos($this->data, "PK\x05\x06");
        if ($eocd === false) {
            throw new RuntimeException('Fin d’archive ZIP introuvable (fichier corrompu ou ZIP64).');
        }

        $count = unpack('v', substr($this->data, $eocd + 10, 2))[1];
        $offset = unpack('V', substr($this->data, $eocd + 16, 4))[1];

        for ($i = 0; $i < $count; $i++) {
            if (substr($this->data, $offset, 4) !== "PK\x01\x02") {
                break;
            }

            $method = unpack('v', substr($this->data, $offset + 10, 2))[1];
            $compressedSize = unpack('V', substr($this->data, $offset + 20, 4))[1];
            $nameLength = unpack('v', substr($this->data, $offset + 28, 2))[1];
            $extraLength = unpack('v', substr($this->data, $offset + 30, 2))[1];
            $commentLength = unpack('v', substr($this->data, $offset + 32, 2))[1];
            $localOffset = unpack('V', substr($this->data, $offset + 42, 4))[1];
            $name = substr($this->data, $offset + 46, $nameLength);

            $this->entries[$name] = [
                'method' => $method,
                'compressed_size' => $compressedSize,
                'local_offset' => $localOffset,
            ];

            $offset += 46 + $nameLength + $extraLength + $commentLength;
        }
    }
}
