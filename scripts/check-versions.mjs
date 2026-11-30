/**
 * Checks that the Composer package and @artisanpack-ui/ecommerce-admin-core
 * carry one version, and that a tag (when given) matches it.
 *
 * Usage: node scripts/check-versions.mjs [vX.Y.Z]
 *
 * The version lives in EcommerceAdminInertiaServiceProvider::VERSION and in
 * packages/ecommerce-admin-core/package.json. All four packages of the
 * satellite (Composer, -core, -react, -vue) share one version number.
 */
import { readFileSync } from 'node:fs';

const provider = readFileSync(new URL('../src/EcommerceAdminInertiaServiceProvider.php', import.meta.url), 'utf8');
const match = provider.match(/public const VERSION = '([^']+)';/);
const php = match ? match[1] : null;
const core = JSON.parse(readFileSync(new URL('../packages/ecommerce-admin-core/package.json', import.meta.url), 'utf8')).version;
const tag = process.argv[2] ? process.argv[2].replace(/^v/, '') : null;

const problems = [];

if (null === php) {
  problems.push('EcommerceAdminInertiaServiceProvider::VERSION was not found.');
} else if (php !== core) {
  problems.push(`EcommerceAdminInertiaServiceProvider::VERSION (${php}) and @artisanpack-ui/ecommerce-admin-core (${core}) differ.`);
}

if (null !== tag && tag !== core) {
  problems.push(`The tag (${tag}) does not match the package version (${core}).`);
}

if (problems.length > 0) {
  for (const problem of problems) {
    console.error(`::error::${problem}`);
  }

  process.exit(1);
}

console.log(`Version ${core} matches${null === tag ? '' : ' the tag'}.`);
