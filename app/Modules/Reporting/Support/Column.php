<?php

namespace App\Modules\Reporting\Support;

/** One report column. `sensitive` columns (and any column with a permission) are offered only to people who hold it. */
final class Column
{
    /**
     * @param  'text'|'number'|'date'|'badge'  $type
     * @param  'standard'|'personal'|'sensitive'  $sensitivity
     */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly string $type = 'text',
        public readonly bool $default = true,
        public readonly bool $sortable = false,
        public readonly string $sensitivity = 'standard',
        public readonly ?string $permission = null,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'key' => $this->key, 'label' => $this->label, 'type' => $this->type, 'default' => $this->default,
            'sortable' => $this->sortable, 'sensitivity' => $this->sensitivity,
        ];
    }
}
