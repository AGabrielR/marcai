<?php

namespace Tests\Feature;

use App\Http\Controllers\AppManifestController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TenantTestCase;

class ShortNameTest extends TenantTestCase
{
    use RefreshDatabase;

    protected function short(string $name): string
    {
        $method = new \ReflectionMethod(AppManifestController::class, 'shortName');

        return $method->invoke(app(AppManifestController::class), $name);
    }

    public function test_a_short_name_is_kept_whole(): void
    {
        $this->assertSame('Candy', $this->short('Candy'));
    }

    public function test_it_never_ends_on_a_dangling_connector(): void
    {
        $this->assertSame('Forno', $this->short('Forno & Afeto'));
        $this->assertSame('Casa', $this->short('Casa de Bolos Doces'));
        $this->assertSame('Salão', $this->short('Salão e Estética Aurora'));
    }

    public function test_it_fits_as_many_whole_words_as_it_can(): void
    {
        $this->assertSame('Studio Bella', $this->short('Studio Bella Unhas'));
    }

    public function test_a_single_long_word_is_cut(): void
    {
        $this->assertSame('Superlonguis', $this->short('Superlonguissimonome'));
    }
}
