export interface HomeMenuCard {
  id: string;
  title: string;
  desc: string;
  label: string | null;
  image: string;
  active: boolean;
}

export const MAX_HOME_MENU_CARDS = 12;
export const FALLBACK_HOME_MENU_IMAGE = '/images/entrada_pop_horizontal.webp';

const ALLOWED_IMAGE_HOSTS = new Set([
  'popgastropub.com',
  'api.popgastropub.com',
  'lh3.googleusercontent.com',
  'images.unsplash.com',
]);

export const DEFAULT_HOME_MENU_CARDS: HomeMenuCard[] = [
  {
    id: 'sushi',
    title: 'SUSHI',
    desc: 'Desde los clásicos hasta nuestras creaciones de autor más atrevidas.',
    label: '+40 ROLLOS',
    image:
      'https://lh3.googleusercontent.com/aida-public/AB6AXuD9kTHDsuiCabDHLAfJabzfToXl0cT3kjxv6nQEX_-4emjl_Kux7cXp8cLkrZFnUMtOEhe0G8ka-ZzS2hLukUzIv6PBjS5q866TQAQjoEGB9c2c4lDsi2RLCy46svcotEjwaEPVRrUYs_O3u3pqE1GPLZxSXxkhI67_VrWLVDzgUE4bho9aPUzM-jcOiqfTcHJp_GnTLfnlpcQ8lgnr87LZPx_D33ug3FUpYoUB7yn3jKRFnzaqQRIrMOMi3w6Mn-atgDSWBb7AVdY0',
    active: true,
  },
  {
    id: 'alitas',
    title: 'ALITAS',
    desc: 'El toque crujiente perfecto con nuestras salsas secretas.',
    label: null,
    image:
      'https://lh3.googleusercontent.com/aida-public/AB6AXuAmphbDn-VT8VJNw_NPHrq7A3Mzru80oPQhvGoPpdqOuXHx4daVcENbnRr4unk1Yva7rOy8nYgQs0K1k5cSdIndhdDrHlUZJRVNpi50vwledv5qtYAmF3kcimqsK82UMvkp9-uUhb_IY5gbSIxUGYNZnUKZHPzFOzyb7pGHOgxvjfEiY7XV-zo1vj88d7g113O3X0Tk2z-CRy5hWnuaG5fBnmO3kuXkKvQtTy4mlhbPUEkD-gii-uS-VHTJ33AhZZzPmGhks7vRdwTT',
    active: true,
  },
  {
    id: 'boneless',
    title: 'BONELESS',
    desc: 'Pechuga de pollo seleccionada, empanizada al momento.',
    label: null,
    image:
      'https://lh3.googleusercontent.com/aida-public/AB6AXuA6pmnnEyH_-sg9my2JV8Q1Irm2H-v8kJXmEk5v0SXTx5D11Mz3eVhu5ZhgPJ5_g5fcc-hVvkSpsDGDw9yFSgs0dtp0O5_JV1LeR0x5-l4pNTYJsif15JkrAyGIPI8vPCISf75wQh47q9YT6LvoSVUfePkuk3yicSph-7rOb78Coj4Re1J85HG5QbmYACkivpX5r8ihTH8Z67ZP28blo7PCuTyUt4v9xev1fhv5BolsBS6NEpdHmNFM8GtZQ6JlOaj4egzOHrhI0co8',
    active: true,
  },
  {
    id: 'crepas',
    title: 'CREPAS',
    desc: 'Dulces o saladas, preparadas con nuestra receta tradicional.',
    label: null,
    image:
      'https://lh3.googleusercontent.com/aida-public/AB6AXuAeJVETMzeX-9hOA-VDkzF8FOz7Hboj2-tY-vK2y9GaDY0_EB4dnwMJUGrMo6_Y3B9806TrqAx22FMN02BAGx5bbw2-_ag4KpuqBxWRGom9CYXECMzk9BSv9c9YpMBVSh4bXZ3JpXZ1ZbQYyNrW-fbTXN257VpNVHRObxY5ndmzYiQ4shaJDZjLhKPrEgVqKGhJiziCjrJlyloIfn_35wivdjygDOujHaec01868RI8QIBo0Kqv1D-pdfjqW8DEcGum_QYg5j2SPs2f',
    active: true,
  },
  {
    id: 'bebidas',
    title: 'BEBIDAS',
    desc: 'Coctelería, refrescos y nuestras mezclas especiales.',
    label: null,
    image:
      'https://lh3.googleusercontent.com/aida-public/AB6AXuDhB15iQu03HIIqavgiNf-9AJv6EThSEyo_x7ctcEr7GuGU6qYABqtCnv5QOnr0MtG0ZjxCd5oImdefRYszY_OdKjfyj2_uSriKpe8V7a1mgYTO0nBZ-ALmwKxf83IJmFslkaRWKNN6K2U6_l8eGgbXMlULCjL5CoFTN5xn-LRB_f3tm3Lt6amoKoeWN_2JW2byO8Z6koivqzUuw5pXjWu99k61LyA_za_i7rStW_qFL8oX2GJkMdBekuJbhY5xzPBv40ozfr1TIsG2',
    active: true,
  },
  {
    id: 'snacks',
    title: 'SNACKS',
    desc: 'Para picar y compartir con amigos.',
    label: null,
    image:
      'https://lh3.googleusercontent.com/aida-public/AB6AXuCczlIB9qBBqo6f4pv2oprZrObXWF1SjYO8ucdsCJAk_UHGSAZm76b3BIGT2PDLPvZT8O9YntXBNUNL9mWtGBOGRbTuJnNjC6fWlAjnNugoBZim2BfjJRp58NSe4YcL4PscvoFwBHRCgPLz65q7GlwNd1-aaC7fdGDm9OfCDkwpBHhft9zzhBkaWsoAQNFV1z7B3Y9mz7rAvRcAVSZ4BYNLCMc0m2B71yx-ecAHV54nr6BNNC4SjI70kR7ylGA3cvv1tCSinL5G9roK',
    active: true,
  },
];

export function getSupportedHomeImageUrl(value?: string | null): string | null {
  if (!value) return null;
  const trimmed = value.trim();
  if (!trimmed) return null;

  if (trimmed.startsWith('/images/') && !trimmed.includes('..')) {
    return trimmed;
  }

  try {
    const url = new URL(trimmed);
    return url.protocol === 'https:' && ALLOWED_IMAGE_HOSTS.has(url.hostname.toLowerCase())
      ? trimmed
      : null;
  } catch {
    return null;
  }
}

/** Drops emojis from titles saved before the site switched to icons. */
export function stripEmoji(text: string): string {
  return text.replace(/[\p{Extended_Pictographic}\uFE0F\u200D]/gu, '').trim();
}
