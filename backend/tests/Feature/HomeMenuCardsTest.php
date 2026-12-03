<?php

namespace Tests\Feature;

use App\Http\Controllers\HomeConfigController;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HomeMenuCardsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::forget(HomeConfigController::CACHE_KEY);

        $this->admin = User::create([
            'name' => 'Home Admin',
            'email' => 'home-admin@test.com',
            'password' => bcrypt('password'),
            'role' => 'admin',
        ]);
    }

    public function test_public_endpoint_returns_default_cards_without_exposing_other_settings(): void
    {
        Setting::setGroup('seguridad', ['two_factor' => 'true', 'secret_note' => 'internal']);

        $response = $this->getJson('/api/home/menu-cards');

        $response->assertOk()
            ->assertJsonCount(6, 'data')
            ->assertJsonFragment(['id' => 'sushi', 'label' => '+40 ROLLOS'])
            ->assertJsonMissing(['secret_note' => 'internal']);
    }

    public function test_admin_can_upload_home_image_and_serve_it_publicly(): void
    {
        Storage::fake('public');

        $upload = $this->actingAs($this->admin)->postJson('/api/admin/upload', [
            'file' => UploadedFile::fake()->image('temporada.jpg'),
            'folder' => 'home',
        ]);

        $upload->assertCreated();
        $path = $upload->json('path');

        $this->assertStringStartsWith('home/', $path);
        Storage::disk('public')->assertExists($path);

        $this->get('/api/storage/' . $path)->assertOk();
    }

    public function test_admin_can_add_edit_reorder_hide_and_invalidate_cache(): void
    {
        // Warm cache with defaults first
        $this->getJson('/api/home/menu-cards')->assertOk()->assertJsonCount(6, 'data');

        $cards = [
            [
                'id' => 'temporada',
                'title' => '🔥 TEMPORADA',
                'desc' => 'Rollos especiales de invierno.',
                'label' => 'NUEVO',
                'image' => '/images/sushi_1.webp',
                'active' => true,
            ],
            [
                'id' => 'sushi',
                'title' => '🍣 SUSHI PREMIUM',
                'desc' => 'Nueva descripción editada.',
                'label' => 'TOP',
                'image' => 'https://api.popgastropub.com/api/storage/home/00000000-0000-0000-0000-000000000001.webp',
                'active' => true,
            ],
            [
                'id' => 'oculta',
                'title' => '🍨 POSTRES',
                'desc' => 'Oculta temporalmente.',
                'label' => null,
                'image' => '/images/mixologia_1.webp',
                'active' => false,
            ],
        ];

        $this->actingAs($this->admin)->putJson('/api/admin/configuracion', [
            'group' => 'home_menu',
            'data' => ['cards' => $cards],
        ])->assertOk();

        // Admin index returns all 3 cards including inactive
        $this->actingAs($this->admin)->getJson('/api/admin/configuracion')
            ->assertOk()
            ->assertJsonCount(3, 'home_menu.cards')
            ->assertJsonFragment(['id' => 'oculta', 'active' => false]);

        // Public endpoint returns only the 2 active cards in exact order
        $public = $this->getJson('/api/home/menu-cards')->assertOk();
        $public->assertJsonCount(2, 'data');
        $this->assertSame(['temporada', 'sushi'], array_column($public->json('data'), 'id'));
        $this->assertSame('NUEVO', $public->json('data.0.label'));
    }

    public function test_rejects_disallowed_domains_missing_titles_duplicate_ids_and_over_limit(): void
    {
        $this->actingAs($this->admin)->putJson('/api/admin/configuracion', [
            'group' => 'home_menu',
            'data' => [
                'cards' => [
                    [
                        'id' => 'bad_domain',
                        'title' => 'Test',
                        'desc' => '',
                        'label' => null,
                        'image' => 'https://evil.example.com/photo.jpg',
                        'active' => true,
                    ],
                ],
            ],
        ])->assertUnprocessable()->assertJsonValidationErrors(['data.cards.0.image']);

        $this->actingAs($this->admin)->putJson('/api/admin/configuracion', [
            'group' => 'home_menu',
            'data' => [
                'cards' => [
                    ['id' => 'dup', 'title' => '', 'desc' => '', 'label' => null, 'image' => '/images/sushi_1.webp', 'active' => true],
                    ['id' => 'dup', 'title' => 'Dos', 'desc' => '', 'label' => null, 'image' => '/images/sushi_1.webp', 'active' => true],
                ],
            ],
        ])->assertUnprocessable()->assertJsonValidationErrors(['data.cards.0.title', 'data.cards.0.id', 'data.cards.1.id']);

        $tooMany = [];
        for ($i = 0; $i < 13; $i++) {
            $tooMany[] = [
                'id' => "cat_{$i}",
                'title' => "Cat {$i}",
                'desc' => '',
                'label' => null,
                'image' => '/images/sushi_1.webp',
                'active' => true,
            ];
        }

        $this->actingAs($this->admin)->putJson('/api/admin/configuracion', [
            'group' => 'home_menu',
            'data' => ['cards' => $tooMany],
        ])->assertUnprocessable()->assertJsonValidationErrors(['data.cards']);
    }

    public function test_deletes_orphaned_home_images_when_replaced_while_preserving_referenced_ones(): void
    {
        Storage::fake('public');

        $oldPath = 'home/11111111-1111-1111-1111-111111111111.webp';
        $keptPath = 'home/22222222-2222-2222-2222-222222222222.webp';
        Storage::disk('public')->put($oldPath, 'old-image');
        Storage::disk('public')->put($keptPath, 'kept-image');

        $this->actingAs($this->admin)->putJson('/api/admin/configuracion', [
            'group' => 'home_menu',
            'data' => [
                'cards' => [
                    [
                        'id' => 'sushi',
                        'title' => 'Sushi',
                        'desc' => '',
                        'label' => null,
                        'image' => 'https://api.popgastropub.com/api/storage/' . $oldPath,
                        'active' => true,
                    ],
                    [
                        'id' => 'alitas',
                        'title' => 'Alitas',
                        'desc' => '',
                        'label' => null,
                        'image' => 'https://api.popgastropub.com/api/storage/' . $keptPath,
                        'active' => true,
                    ],
                ],
            ],
        ])->assertOk();

        // Replace sushi image with a local asset while keeping alitas image
        $this->actingAs($this->admin)->putJson('/api/admin/configuracion', [
            'group' => 'home_menu',
            'data' => [
                'cards' => [
                    [
                        'id' => 'sushi',
                        'title' => 'Sushi',
                        'desc' => '',
                        'label' => null,
                        'image' => '/images/sushi_1.webp',
                        'active' => true,
                    ],
                    [
                        'id' => 'alitas',
                        'title' => 'Alitas',
                        'desc' => '',
                        'label' => null,
                        'image' => 'https://api.popgastropub.com/api/storage/' . $keptPath,
                        'active' => true,
                    ],
                ],
            ],
        ])->assertOk();

        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($keptPath);
    }
}
