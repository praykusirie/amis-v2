<?php

namespace App\Modules\Reporting\Support;

/**
 * A typed filter. select: the value must be one of the options. id: a positive id whose scope the definition checks. date: a real Y-m-d date.
 * text: free text up to 100 characters. A default is applied when the URL has no value.
 */
final class Filter
{
    /**
     * @param  'select'|'id'|'text'|'date'  $kind
     * @param  list<array{value: string, label: string, group?: string, classes?: list<string>}>  $options
     */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly string $kind,
        public readonly array $options = [],
        public readonly ?string $default = null,
        public readonly bool $required = false,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'key' => $this->key, 'label' => $this->label, 'kind' => $this->kind, 'options' => $this->options,
            'default' => $this->default, 'required' => $this->required,
        ];
    }
}
