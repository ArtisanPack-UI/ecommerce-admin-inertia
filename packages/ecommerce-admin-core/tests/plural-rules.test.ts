import { pluralIndex } from '../src';
import pluralIndexFixture from './fixtures/plural-index.json';

/**
 * `MessageSelector::getPluralIndex()` results for every locale Laravel
 * knows, generated with PHP, so the port cannot drift from the server.
 */
const fixture = pluralIndexFixture as {
  numbers: number[];
  locales: Record<string, number[]>;
};

describe('plural rules match Laravel', () => {
  it.each(Object.entries(fixture.locales))('%s', (locale, expected) => {
    expect(fixture.numbers.map((n) => pluralIndex(locale, n))).toEqual(expected);
  });
});
