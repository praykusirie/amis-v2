// laravel-vite-plugin blocks Vitest in CI (CI env var is set, command is not 'build').
// Setting this before Vite initialises bypasses the check; it does not affect production builds.
process.env['LARAVEL_BYPASS_ENV_CHECK'] = '1';

export { default } from './vite.config.js';
