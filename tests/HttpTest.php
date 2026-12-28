<?php

declare(strict_types=1);

namespace TanzaniaDevKit\LaravelGeo\Tests;

use Illuminate\Support\Facades\Route;
use TanzaniaDevKit\LaravelGeo\Tests\Fixtures\LocationController;

/**
 * The package inside a running application: routes, controllers, JSON
 * responses and request validation, as the README describes them.
 */
final class HttpTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        Route::get('/geo/regions', [LocationController::class, 'regions']);
        Route::get('/geo/regions/{region}/districts', [LocationController::class, 'districts']);
        Route::get('/geo/districts/{district}/wards', [LocationController::class, 'wards']);
        Route::get('/geo/search', [LocationController::class, 'search']);
        Route::post('/addresses', [LocationController::class, 'store']);
    }

    public function testDependentDropdowns(): void
    {
        $regions = $this->getJson('/geo/regions')->assertOk()->assertJsonCount(31);
        $regions->assertJsonPath('0', ['id' => 'TZ-REG-ARUSHA', 'name' => 'Arusha', 'level' => 'region', 'country_code' => 'TZ', 'parent_id' => null]);

        $districts = $this->getJson('/geo/regions/TZ-REG-ARUSHA/districts')->assertOk()->assertJsonCount(6);
        self::assertSame(
            ['Arumeru', 'Arusha', 'Karatu', 'Longido', 'Monduli', 'Ngorongoro'],
            array_column((array) $districts->json(), 'name'),
        );
        $districts->assertJsonPath('0.region_id', 'TZ-REG-ARUSHA');

        $this->getJson('/geo/districts/TZ-DIS-ARUSHA-ARUMERU/wards')
            ->assertOk()
            ->assertJsonCount(53)
            ->assertJsonPath('0', ['id' => 'TZ-WRD-ARUSHA-ARUMERU-AKHERI', 'name' => 'Akheri']);
    }

    public function testAnUnknownParentGivesAnEmptyListNotAnError(): void
    {
        $this->getJson('/geo/regions/TZ-REG-NOWHERE/districts')->assertOk()->assertExactJson([]);
        $this->getJson('/geo/districts/anything/wards')->assertOk()->assertExactJson([]);
    }

    public function testAutocomplete(): void
    {
        $this->getJson('/geo/search?q=morogro')
            ->assertOk()
            ->assertJsonPath('0.name', 'Morogoro')
            ->assertJsonPath('0.level', 'region');

        self::assertLessThanOrEqual(8, count((array) $this->getJson('/geo/search?q=ma')->json()));
        $this->getJson('/geo/search')->assertStatus(422);
    }

    public function testStoringAnAddress(): void
    {
        $address = ['region_id' => 'TZ-REG-ARUSHA', 'district_id' => 'TZ-DIS-ARUSHA-ARUMERU', 'ward_id' => 'TZ-WRD-ARUSHA-ARUMERU-AKHERI'];

        $this->postJson('/addresses', $address)->assertCreated()->assertExactJson($address);

        $this->postJson('/addresses', ['ward_id' => 'TZ-WRD-TANGA-TANGA-MAJENGO'] + $address)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['ward_id' => 'The selected ward id does not belong to the selected district id.'])
            ->assertJsonMissingValidationErrors(['region_id', 'district_id']);

        $this->postJson('/addresses', ['region_id' => 'Arusha'] + $address)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['region_id' => 'The selected region id is not a known region.']);

        $this->postJson('/addresses', [])->assertStatus(422)->assertJsonValidationErrors(['region_id', 'district_id', 'ward_id']);
    }

    public function testTheSameResponsesWithTheCacheOn(): void
    {
        $plain = [
            $this->getJson('/geo/regions/TZ-REG-ARUSHA/districts')->getContent(),
            $this->getJson('/geo/districts/TZ-DIS-ARUSHA-ARUMERU/wards')->getContent(),
            $this->getJson('/geo/search?q=morogro')->getContent(),
        ];
        $this->enableCache();

        for ($attempt = 0; $attempt < 2; $attempt++) {
            self::assertSame($plain, [
                $this->getJson('/geo/regions/TZ-REG-ARUSHA/districts')->getContent(),
                $this->getJson('/geo/districts/TZ-DIS-ARUSHA-ARUMERU/wards')->getContent(),
                $this->getJson('/geo/search?q=morogro')->getContent(),
            ]);
        }
    }
}
