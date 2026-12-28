<?php

declare(strict_types=1);

namespace TanzaniaDevKit\LaravelGeo\Tests;

use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use TanzaniaDevKit\LaravelGeo\Rules\LocationId;

final class LocationIdRuleTest extends TestCase
{
    private const REGION = 'TZ-REG-ARUSHA';
    private const DISTRICT = 'TZ-DIS-ARUSHA-ARUMERU';
    private const WARD = 'TZ-WRD-ARUSHA-ARUMERU-AKHERI';
    private const OTHER_REGION = 'TZ-REG-MWANZA';
    private const OTHER_DISTRICT = 'TZ-DIS-TANGA-TANGA';

    /** @return iterable<string, array{LocationId, mixed, bool}> */
    public static function levels(): iterable
    {
        yield 'a region as a region' => [LocationId::region(), self::REGION, true];
        yield 'a district as a region' => [LocationId::region(), self::DISTRICT, false];
        yield 'a ward as a region' => [LocationId::region(), self::WARD, false];
        yield 'a district as a district' => [LocationId::district(), self::DISTRICT, true];
        yield 'a region as a district' => [LocationId::district(), self::REGION, false];
        yield 'a ward as a ward' => [LocationId::ward(), self::WARD, true];
        yield 'a district as a ward' => [LocationId::ward(), self::DISTRICT, false];
        yield 'any: region' => [LocationId::any(), self::REGION, true];
        yield 'any: district' => [LocationId::any(), self::DISTRICT, true];
        yield 'any: ward' => [LocationId::any(), self::WARD, true];
        yield 'unknown' => [LocationId::any(), 'TZ-REG-NOWHERE', false];
        yield 'wrong case' => [LocationId::region(), 'tz-reg-arusha', false];
        yield 'surrounding space' => [LocationId::region(), ' TZ-REG-ARUSHA', false];
        yield 'a name, not an identifier' => [LocationId::region(), 'Arusha', false];
        yield 'an integer' => [LocationId::any(), 123, false];
        yield 'an array' => [LocationId::any(), [self::REGION], false];
        yield 'a boolean' => [LocationId::any(), true, false];
    }

    #[DataProvider('levels')]
    public function testLevels(LocationId $rule, mixed $value, bool $passes): void
    {
        self::assertSame($passes, Validator::make(['location' => $value], ['location' => [$rule]])->passes());
    }

    public function testWithinAFixedParent(): void
    {
        $passes = static fn(LocationId $rule, string $value): bool => Validator::make(['x' => $value], ['x' => [$rule]])->passes();

        self::assertTrue($passes(LocationId::district()->within(self::REGION), self::DISTRICT));
        self::assertFalse($passes(LocationId::district()->within(self::OTHER_REGION), self::DISTRICT));
        self::assertTrue($passes(LocationId::ward()->within(self::DISTRICT), self::WARD));
        self::assertTrue($passes(LocationId::ward()->within(self::REGION), self::WARD), 'a ward is inside its region too');
        self::assertFalse($passes(LocationId::ward()->within(self::OTHER_DISTRICT), self::WARD));
        self::assertFalse($passes(LocationId::ward()->within(self::OTHER_REGION), self::WARD));
        self::assertFalse($passes(LocationId::region()->within(self::REGION), self::REGION), 'a region is inside nothing');
        self::assertFalse($passes(LocationId::ward()->within(self::WARD), self::WARD), 'a record is not inside itself');
        self::assertFalse($passes(LocationId::ward()->within('TZ-DIS-NOWHERE'), self::WARD));
        self::assertTrue($passes(LocationId::any()->within(self::REGION), self::DISTRICT));
        self::assertTrue($passes(LocationId::any()->within(self::REGION), self::WARD));
    }

    public function testAConsistentAddressPasses(): void
    {
        $validator = Validator::make(
            ['region_id' => self::REGION, 'district_id' => self::DISTRICT, 'ward_id' => self::WARD],
            self::addressRules(),
        );

        self::assertTrue($validator->passes());
        self::assertSame(['region_id' => self::REGION, 'district_id' => self::DISTRICT, 'ward_id' => self::WARD], $validator->validated());
    }

    public function testAnInconsistentAddressFailsOnTheFieldThatDoesNotFit(): void
    {
        $errors = Validator::make(
            ['region_id' => self::OTHER_REGION, 'district_id' => self::DISTRICT, 'ward_id' => self::WARD],
            self::addressRules(),
        )->errors();

        self::assertSame(
            ['district_id' => ['The selected district id does not belong to the selected region id.']],
            $errors->toArray(),
        );

        $errors = Validator::make(
            ['region_id' => self::REGION, 'district_id' => 'TZ-DIS-ARUSHA-ARUSHA', 'ward_id' => self::WARD],
            self::addressRules(),
        )->errors();

        self::assertSame(['ward_id' => ['The selected ward id does not belong to the selected district id.']], $errors->toArray());
    }

    public function testAMissingParentFieldFails(): void
    {
        $rules = ['ward_id' => [LocationId::ward()->withinField('district_id')]];

        self::assertFalse(Validator::make(['ward_id' => self::WARD], $rules)->passes());
        self::assertFalse(Validator::make(['ward_id' => self::WARD, 'district_id' => null], $rules)->passes());
        self::assertFalse(Validator::make(['ward_id' => self::WARD, 'district_id' => ['x']], $rules)->passes());
        self::assertTrue(Validator::make(['ward_id' => self::WARD, 'district_id' => self::DISTRICT], $rules)->passes());
    }

    public function testMessages(): void
    {
        $message = static fn(LocationId $rule, mixed $value): string => Validator::make(['home' => $value], ['home' => [$rule]])->errors()->first('home');

        self::assertSame('The selected home is not a known region.', $message(LocationId::region(), 'nope'));
        self::assertSame('The selected home is not a known district.', $message(LocationId::district(), 'nope'));
        self::assertSame('The selected home is not a known ward.', $message(LocationId::ward(), 'nope'));
        self::assertSame('The selected home is not a known location.', $message(LocationId::any(), 'nope'));
        self::assertSame('The selected home is not in Mwanza.', $message(LocationId::ward()->within(self::OTHER_REGION), self::WARD));
        self::assertSame('The selected home is not in TZ-REG-NOWHERE.', $message(LocationId::ward()->within('TZ-REG-NOWHERE'), self::WARD));
        self::assertSame('', $message(LocationId::ward()->within(self::REGION), self::WARD));
    }

    public function testCustomAttributeNamesAndTranslationsAreHonoured(): void
    {
        $validator = Validator::make(
            ['region_id' => self::OTHER_REGION, 'district_id' => self::DISTRICT],
            ['district_id' => [LocationId::district()->withinField('region_id')]],
            [],
            ['region_id' => 'region', 'district_id' => 'district'],
        );
        self::assertSame('The selected district does not belong to the selected region.', $validator->errors()->first('district_id'));

        // An application overrides package translations with lang/vendor/tanzania-geo/…; adding lines at run time is equivalent.
        app('translator')->addLines(['validation.ward' => 'Kata :attribute haijulikani.'], 'sw', 'tanzania-geo');
        app()->setLocale('sw');
        $validator = Validator::make(['kata' => 'nope'], ['kata' => [LocationId::ward()]]);
        self::assertSame('Kata kata haijulikani.', $validator->errors()->first('kata'));

        // A locale with no translation falls back to English.
        app()->setLocale('fr');
        $validator = Validator::make(['ward' => 'nope'], ['ward' => [LocationId::ward()]]);
        self::assertSame('The selected ward is not a known ward.', $validator->errors()->first('ward'));
    }

    public function testArraysOfItemsReadTheParentFromTheSameItem(): void
    {
        $rules = [
            'addresses.*.district_id' => ['required', LocationId::district()],
            'addresses.*.ward_id' => ['required', LocationId::ward()->withinField('addresses.*.district_id')],
        ];
        $data = ['addresses' => [
            ['district_id' => self::DISTRICT, 'ward_id' => self::WARD],
            ['district_id' => self::OTHER_DISTRICT, 'ward_id' => 'TZ-WRD-TANGA-TANGA-MAJENGO'],
        ]];
        self::assertTrue(Validator::make($data, $rules)->passes());

        // Swap the wards: each is now paired with the other item's district.
        $data['addresses'][0]['ward_id'] = 'TZ-WRD-TANGA-TANGA-MAJENGO';
        $data['addresses'][1]['ward_id'] = self::WARD;
        self::assertSame(
            ['addresses.0.ward_id', 'addresses.1.ward_id'],
            array_keys(Validator::make($data, $rules)->errors()->toArray()),
        );
    }

    public function testCombinesWithLaravelsOwnRules(): void
    {
        $rules = ['ward_id' => ['nullable', 'string', LocationId::ward()]];

        self::assertTrue(Validator::make(['ward_id' => null], $rules)->passes());
        self::assertTrue(Validator::make([], $rules)->passes());
        self::assertTrue(Validator::make(['ward_id' => self::WARD], $rules)->passes());
        self::assertFalse(Validator::make(['ward_id' => 'nope'], $rules)->passes());
        self::assertFalse(Validator::make(['ward_id' => ''], ['ward_id' => ['required', LocationId::ward()]])->passes());
    }

    public function testTheRuleUsesTheServiceFromTheContainer(): void
    {
        // With the cache on, validation still gives the same verdicts.
        $this->enableCache();

        for ($attempt = 0; $attempt < 2; $attempt++) {
            self::assertTrue(Validator::make(
                ['region_id' => self::REGION, 'district_id' => self::DISTRICT, 'ward_id' => self::WARD],
                self::addressRules(),
            )->passes());
            self::assertFalse(Validator::make(['ward_id' => 'nope'], ['ward_id' => [LocationId::ward()]])->passes());
        }
    }

    /** @return array<string, list<string|LocationId>> */
    private static function addressRules(): array
    {
        return [
            'region_id' => ['required', LocationId::region()],
            'district_id' => ['required', LocationId::district()->withinField('region_id')],
            'ward_id' => ['required', LocationId::ward()->withinField('district_id')],
        ];
    }
}
