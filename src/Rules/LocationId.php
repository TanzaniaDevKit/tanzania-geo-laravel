<?php

declare(strict_types=1);

namespace TanzaniaDevKit\LaravelGeo\Rules;

use Illuminate\Container\Container;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Contracts\Validation\ValidatorAwareRule;
use Illuminate\Support\Arr;
use TanzaniaDevKit\LaravelGeo\GeoService;
use TanzaniaDevKit\TanzaniaGeo\District;
use TanzaniaDevKit\TanzaniaGeo\Location;
use TanzaniaDevKit\TanzaniaGeo\Ward;

/**
 * Validates that a value is the identifier of a known region, district or ward,
 * and optionally that it lies inside another one.
 *
 *     'region_id'   => ['required', LocationId::region()],
 *     'district_id' => ['required', LocationId::district()->withinField('region_id')],
 *     'ward_id'     => ['required', LocationId::ward()->withinField('district_id')],
 *
 * It answers "does this identifier exist in the embedded dataset". It is not
 * verification against a government register.
 */
final class LocationId implements ValidationRule, DataAwareRule, ValidatorAwareRule
{
    private ?string $parentId = null;

    private ?string $parentField = null;

    /** @var array<array-key, mixed> */
    private array $data = [];

    private ?Validator $validator = null;

    /**
     * @param 'region'|'district'|'ward'|null $level null accepts any level
     */
    private function __construct(private readonly ?string $level) {}

    /** The value must be the identifier of a region. */
    public static function region(): self
    {
        return new self('region');
    }

    /** The value must be the identifier of a district. */
    public static function district(): self
    {
        return new self('district');
    }

    /** The value must be the identifier of a ward. */
    public static function ward(): self
    {
        return new self('ward');
    }

    /** The value must be the identifier of a region, district or ward. */
    public static function any(): self
    {
        return new self(null);
    }

    /**
     * The record must lie inside this region or district: a district inside a
     * region, a ward inside a district or a region.
     */
    public function within(string $parentId): static
    {
        $this->parentId = $parentId;
        $this->parentField = null;

        return $this;
    }

    /**
     * The record must lie inside the region or district whose identifier was
     * submitted in another field. If that field is missing, validation fails.
     *
     * In an array of items, write the field with `*` and it is read from the
     * same item: on `addresses.*.ward_id`, `withinField('addresses.*.district_id')`.
     */
    public function withinField(string $field): static
    {
        $this->parentField = $field;
        $this->parentId = null;

        return $this;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function setValidator(Validator $validator): static
    {
        $this->validator = $validator;

        return $this;
    }

    public function validate(string $attribute, mixed $value, \Closure $fail): void
    {
        $geo = Container::getInstance()->make(GeoService::class);
        $record = is_string($value) ? match ($this->level) {
            'region' => $geo->regionById($value),
            'district' => $geo->districtById($value),
            'ward' => $geo->wardById($value),
            null => $geo->locationById($value),
        } : null;

        if ($record === null) {
            $fail('tanzania-geo::validation.' . ($this->level ?? 'location'))->translate();

            return;
        }

        if ($this->parentField !== null) {
            $field = self::sameItem($this->parentField, $attribute);
            $parentId = Arr::get($this->data, $field);
            if (!is_string($parentId) || !self::isWithin($record, $parentId)) {
                $fail('tanzania-geo::validation.within_field')->translate(['other' => $this->displayName($field)]);
            }
        } elseif ($this->parentId !== null && !self::isWithin($record, $this->parentId)) {
            $parent = $geo->locationById($this->parentId);
            $fail('tanzania-geo::validation.within')->translate(['parent' => $parent === null ? $this->parentId : $parent->name]);
        }
    }

    /**
     * Whether the record lies inside the region or district with this
     * identifier, read from the record's own parent fields.
     */
    private static function isWithin(Location $record, string $ancestorId): bool
    {
        if ($record instanceof Ward) {
            return $record->districtId === $ancestorId || $record->regionId === $ancestorId;
        }

        return $record instanceof District && $record->regionId === $ancestorId;
    }

    /**
     * Replace each `*` in the other field's name with the index the validated
     * attribute has at that position: `items.*.region_id` beside
     * `items.2.district_id` is `items.2.region_id`.
     */
    private static function sameItem(string $field, string $attribute): string
    {
        $segments = explode('.', $field);
        $actual = explode('.', $attribute);
        foreach ($segments as $position => $segment) {
            if ($segment === '*' && isset($actual[$position])) {
                $segments[$position] = $actual[$position];
            }
        }

        return implode('.', $segments);
    }

    /**
     * The other field's name as the validator would show it, honouring custom
     * attribute names.
     */
    private function displayName(string $field): string
    {
        if ($this->validator instanceof \Illuminate\Validation\Validator) {
            return $this->validator->getDisplayableAttribute($field);
        }

        return str_replace('_', ' ', Arr::last(explode('.', $field)) ?? $field);
    }
}
