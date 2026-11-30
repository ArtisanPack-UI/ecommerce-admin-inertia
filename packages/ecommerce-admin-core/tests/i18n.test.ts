import {
  TRANSLATIONS_ELEMENT_ID,
  __,
  choose,
  getLocale,
  loadTranslations,
  makeReplacements,
  pluralIndex,
  setTranslations,
  trans_choice,
} from '../src';

afterEach(() => {
  setTranslations({}, 'en');
  document.body.innerHTML = '';
  document.documentElement.removeAttribute('lang');
});

describe('__', () => {
  it('falls back to the key', () => {
    expect(__('Orders')).toBe('Orders');
  });

  it('translates and replaces placeholders in every case', () => {
    setTranslations({ 'Hello :name, :NAME, :Name': 'Hola :name, :NAME, :Name' }, 'es');

    expect(__('Hello :name, :NAME, :Name', { name: 'ana' })).toBe('Hola ana, ANA, Ana');
  });

  it('replaces longer placeholders first', () => {
    expect(makeReplacements(':count of :counter', { count: 1, counter: 9 })).toBe('1 of 9');
  });
});

describe('trans_choice', () => {
  it('picks the English singular and plural, filling :count', () => {
    const key = ':count order|:count orders';

    expect(trans_choice(key, 1)).toBe('1 order');
    expect(trans_choice(key, 3)).toBe('3 orders');
  });

  it('honors explicit conditions', () => {
    const key = '{0} No orders|{1} One order|[2,*] :count orders';

    expect(trans_choice(key, 0)).toBe('No orders');
    expect(trans_choice(key, 1)).toBe('One order');
    expect(trans_choice(key, 7)).toBe('7 orders');
  });

  it('honors open-ended and bounded ranges', () => {
    expect(choose('[*,0] none|[1,3] few|[4,*] many', -1, 'en')).toBe('none');
    expect(choose('[*,0] none|[1,3] few|[4,*] many', 2, 'en')).toBe('few');
    expect(choose('[*,0] none|[1,3] few|[4,*] many', 9, 'en')).toBe('many');
  });

  it('uses the translated forms and the locale plural rule', () => {
    setTranslations({ ':count item|:count items': ':count article|:count articles' }, 'fr');

    expect(trans_choice(':count item|:count items', 0)).toBe('0 article');
    expect(trans_choice(':count item|:count items', 2)).toBe('2 articles');
  });

  it('lets a replacement override :count', () => {
    expect(trans_choice(':count order|:count orders', 2, { count: 'two' })).toBe('two orders');
  });

  it('falls back to the first form when the rule picks a missing one', () => {
    expect(choose('only', 5, 'en')).toBe('only');
    expect(choose('a|b', 5, 'ar')).toBe('a');
  });
});

describe('pluralIndex', () => {
  it.each([
    ['en', 1, 0],
    ['en', 2, 1],
    ['pt_BR', 0, 1],
    ['fr', 0, 0],
    ['ja', 5, 0],
    ['zh_CN', 5, 0],
    ['ar', 0, 0],
    ['ar', 2, 2],
    ['ar', 5, 3],
    ['ar', 11, 4],
    ['ar', 100, 5],
    ['ru', 21, 0],
    ['ru', 22, 1],
    ['ru', 25, 2],
    ['xx', 3, 0],
  ])('%s with %d → %d', (locale, count, index) => {
    expect(pluralIndex(locale, count)).toBe(index);
  });
});

describe('loadTranslations', () => {
  it('reads the catalogue the root view embeds and the document locale', () => {
    document.documentElement.setAttribute('lang', 'pt-BR');
    document.body.innerHTML = `<script type="application/json" id="${TRANSLATIONS_ELEMENT_ID}">{"Orders":"Pedidos","bad":1}</script>`;

    expect(loadTranslations()).toBe(true);
    expect(__('Orders')).toBe('Pedidos');
    expect(__('bad')).toBe('bad');
    expect(getLocale()).toBe('pt_BR');
  });

  it('takes an explicit locale', () => {
    document.body.innerHTML = `<script type="application/json" id="${TRANSLATIONS_ELEMENT_ID}">{}</script>`;

    expect(loadTranslations(document, 'de')).toBe(true);
    expect(getLocale()).toBe('de');
  });

  it('reports a missing element or invalid JSON', () => {
    expect(loadTranslations()).toBe(false);

    document.body.innerHTML = `<script type="application/json" id="${TRANSLATIONS_ELEMENT_ID}">{oops</script>`;
    expect(loadTranslations()).toBe(false);

    document.body.innerHTML = `<script type="application/json" id="${TRANSLATIONS_ELEMENT_ID}">["a"]</script>`;
    expect(loadTranslations()).toBe(false);
  });
});
