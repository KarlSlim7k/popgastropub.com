<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

class HomeConfigController extends Controller
{
    public const CACHE_KEY = 'home_menu_cards';
    public const MAX_CARDS = 12;
    public const ALLOWED_IMAGE_HOSTS = [
        'api.popgastropub.com',
        'popgastropub.com',
        'images.unsplash.com',
        'lh3.googleusercontent.com',
    ];

    /**
     * Default modular category cards displayed on the Home page when none are configured.
     *
     * @return array<int, array{id: string, title: string, desc: string, label: ?string, image: string, active: bool}>
     */
    public static function defaultCards(): array
    {
        return [
            [
                'id' => 'sushi',
                'title' => '🍣 SUSHI',
                'desc' => 'Desde los clásicos hasta nuestras creaciones de autor más atrevidas.',
                'label' => '+40 ROLLOS',
                'image' => 'https://lh3.googleusercontent.com/aida-public/AB6AXuD9kTHDsuiCabDHLAfJabzfToXl0cT3kjxv6nQEX_-4emjl_Kux7cXp8cLkrZFnUMtOEhe0G8ka-ZzS2hLukUzIv6PBjS5q866TQAQjoEGB9c2c4lDsi2RLCy46svcotEjwaEPVRrUYs_O3u3pqE1GPLZxSXxkhI67_VrWLVDzgUE4bho9aPUzM-jcOiqfTcHJp_GnTLfnlpcQ8lgnr87LZPx_D33ug3FUpYoUB7yn3jKRFnzaqQRIrMOMi3w6Mn-atgDSWBb7AVdY0',
                'active' => true,
            ],
            [
                'id' => 'alitas',
                'title' => '🍗 ALITAS',
                'desc' => 'El toque crujiente perfecto con nuestras salsas secretas.',
                'label' => null,
                'image' => 'https://lh3.googleusercontent.com/aida-public/AB6AXuAmphbDn-VT8VJNw_NPHrq7A3Mzru80oPQhvGoPpdqOuXHx4daVcENbnRr4unk1Yva7rOy8nYgQs0K1k5cSdIndhdDrHlUZJRVNpi50vwledv5qtYAmF3kcimqsK82UMvkp9-uUhb_IY5gbSIxUGYNZnUKZHPzFOzyb7pGHOgxvjfEiY7XV-zo1vj88d7g113O3X0Tk2z-CRy5hWnuaG5fBnmO3kuXkKvQtTy4mlhbPUEkD-gii-uS-VHTJ33AhZZzPmGhks7vRdwTT',
                'active' => true,
            ],
            [
                'id' => 'boneless',
                'title' => '🔥 BONELESS',
                'desc' => 'Pechuga de pollo seleccionada, empanizada al momento.',
                'label' => null,
                'image' => 'https://lh3.googleusercontent.com/aida-public/AB6AXuA6pmnnEyH_-sg9my2JV8Q1Irm2H-v8kJXmEk5v0SXTx5D11Mz3eVhu5ZhgPJ5_g5fcc-hVvkSpsDGDw9yFSgs0dtp0O5_JV1LeR0x5-l4pNTYJsif15JkrAyGIPI8vPCISf75wQh47q9YT6LvoSVUfePkuk3yicSph-7rOb78Coj4Re1J85HG5QbmYACkivpX5r8ihTH8Z67ZP28blo7PCuTyUt4v9xev1fhv5BolsBS6NEpdHmNFM8GtZQ6JlOaj4egzOHrhI0co8',
                'active' => true,
            ],
            [
                'id' => 'crepas',
                'title' => '🥞 CREPAS',
                'desc' => 'Dulces o saladas, preparadas con nuestra receta tradicional.',
                'label' => null,
                'image' => 'https://lh3.googleusercontent.com/aida-public/AB6AXuAeJVETMzeX-9hOA-VDkzF8FOz7Hboj2-tY-vK2y9GaDY0_EB4dnwMJUGrMo6_Y3B9806TrqAx22FMN02BAGx5bbw2-_ag4KpuqBxWRGom9CYXECMzk9BSv9c9YpMBVSh4bXZ3JpXZ1ZbQYyNrW-fbTXN257VpNVHRObxY5ndmzYiQ4shaJDZjLhKPrEgVqKGhJiziCjrJlyloIfn_35wivdjygDOujHaec01868RI8QIBo0Kqv1D-pdfjqW8DEcGum_QYg5j2SPs2f',
                'active' => true,
            ],
            [
                'id' => 'bebidas',
                'title' => '🍹 BEBIDAS',
                'desc' => 'Coctelería, refrescos y nuestras mezclas especiales.',
                'label' => null,
                'image' => 'https://lh3.googleusercontent.com/aida-public/AB6AXuDhB15iQu03HIIqavgiNf-9AJv6EThSEyo_x7ctcEr7GuGU6qYABqtCnv5QOnr0MtG0ZjxCd5oImdefRYszY_OdKjfyj2_uSriKpe8V7a1mgYTO0nBZ-ALmwKxf83IJmFslkaRWKNN6K2U6_l8eGgbXMlULCjL5CoFTN5xn-LRB_f3tm3Lt6amoKoeWN_2JW2byO8Z6koivqzUuw5pXjWu99k61LyA_za_i7rStW_qFL8oX2GJkMdBekuJbhY5xzPBv40ozfr1TIsG2',
                'active' => true,
            ],
            [
                'id' => 'snacks',
                'title' => '🍿 SNACKS',
                'desc' => 'Para picar y compartir con amigos.',
                'label' => null,
                'image' => 'https://lh3.googleusercontent.com/aida-public/AB6AXuCczlIB9qBBqo6f4pv2oprZrObXWF1SjYO8ucdsCJAk_UHGSAZm76b3BIGT2PDLPvZT8O9YntXBNUNL9mWtGBOGRbTuJnNjC6fWlAjnNugoBZim2BfjJRp58NSe4YcL4PscvoFwBHRCgPLz65q7GlwNd1-aaC7fdGDm9OfCDkwpBHhft9zzhBkaWsoAQNFV1z7B3Y9mz7rAvRcAVSZ4BYNLCMc0m2B71yx-ecAHV54nr6BNNC4SjI70kR7ylGA3cvv1tCSinL5G9roK',
                'active' => true,
            ],
        ];
    }

    /**
     * Resolve stored Home menu cards from settings, falling back to defaults.
     *
     * @return array<int, array{id: string, title: string, desc: string, label: ?string, image: string, active: bool}>
     */
    public static function resolveCards(): array
    {
        $settings = Setting::getGroup('home_menu');
        $raw = $settings['cards'] ?? null;
        if (!is_string($raw) || $raw === '') {
            return self::defaultCards();
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return self::defaultCards();
        }

        $cards = [];
        foreach ($decoded as $card) {
            if (!is_array($card) || empty($card['id']) || empty($card['title']) || empty($card['image'])) {
                continue;
            }
            $label = isset($card['label']) ? trim((string) $card['label']) : '';
            $cards[] = [
                'id' => (string) $card['id'],
                'title' => trim((string) $card['title']),
                'desc' => trim((string) ($card['desc'] ?? '')),
                'label' => $label !== '' ? $label : null,
                'image' => trim((string) $card['image']),
                'active' => (bool) ($card['active'] ?? true),
            ];
        }

        return $cards;
    }

    /**
     * Validate that an image URL is either a local /images/ asset or an allowed HTTPS host.
     */
    public static function isAllowedImageUrl(string $url): bool
    {
        $url = trim($url);
        if ($url === '') {
            return false;
        }

        if (preg_match('#^/images/[a-zA-Z0-9._/-]+$#', $url) === 1) {
            return !str_contains($url, '..');
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return $scheme === 'https' && in_array($host, self::ALLOWED_IMAGE_HOSTS, true);
    }

    /**
     * Extract relative disk path (home/<uuid>.<ext>) if URL points to uploaded Home storage.
     */
    public static function extractHomeStoragePath(?string $url): ?string
    {
        if (!$url) {
            return null;
        }

        $path = (string) parse_url($url, PHP_URL_PATH);
        if (preg_match('#^/(?:api/)?storage/(home/[a-f0-9-]+\.(?:jpg|jpeg|png|webp|gif))$#i', $path, $matches) === 1) {
            return $matches[1];
        }

        return null;
    }

    /**
     * Public endpoint returning active Home menu cards in display order.
     */
    public function menuCards()
    {
        $cards = Cache::remember(self::CACHE_KEY, 300, function () {
            return array_values(array_filter(
                self::resolveCards(),
                fn (array $card) => (bool) ($card['active'] ?? true)
            ));
        });

        return response()->json(['data' => $cards]);
    }
}
