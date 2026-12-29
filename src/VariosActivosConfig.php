<?php

declare(strict_types=1);

namespace GlpiPlugin\Variosactivos;

use Glpi\DBAL\JsonFieldInterface;
use Override;

final class VariosActivosConfig implements JsonFieldInterface
{
    public const ITEMTYPE      = 'itemtype';
    /** IDs del desplegable de tipo del activo (p. ej. ComputerType) para filtrar la lista */
    public const TYPES_IDS     = 'types_ids';
    /** 1 = mostrar los activos cuyo tipo NO está en types_ids (lista "otro tipo") */
    public const TYPES_EXCLUDE = 'types_exclude';

    /** @param int[] $types_ids */
    public function __construct(
        private ?string $itemtype = null,
        private array $types_ids = [],
        private bool $types_exclude = false,
    ) {}

    #[Override]
    public static function jsonDeserialize(array $data): self
    {
        return new self(
            itemtype: isset($data[self::ITEMTYPE]) ? (string) $data[self::ITEMTYPE] : null,
            types_ids: self::parseIds($data[self::TYPES_IDS] ?? []),
            types_exclude: (bool) ($data[self::TYPES_EXCLUDE] ?? false),
        );
    }

    #[Override]
    public function jsonSerialize(): array
    {
        return [
            self::ITEMTYPE      => $this->itemtype,
            self::TYPES_IDS     => $this->types_ids,
            self::TYPES_EXCLUDE => (int) $this->types_exclude,
        ];
    }

    public function getItemtype(): ?string
    {
        return $this->itemtype;
    }

    /** @return int[] */
    public function getTypesIds(): array
    {
        return $this->types_ids;
    }

    public function isTypesExclude(): bool
    {
        return $this->types_exclude;
    }

    /**
     * Acepta lista o texto "3,5" (el editor de formularios envía el campo oculto como texto).
     *
     * @return int[]
     */
    public static function parseIds(mixed $value): array
    {
        if (is_string($value)) {
            $value = explode(',', $value);
        }
        if (!is_array($value)) {
            return [];
        }
        $ids = [];
        foreach ($value as $id) {
            if (is_numeric($id) && (int) $id >= 0) {
                $ids[] = (int) $id;
            }
        }
        return array_values(array_unique($ids));
    }
}
