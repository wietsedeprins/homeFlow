import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import { fileURLToPath, URL } from 'node:url';
import { defineConfig, loadEnv, type Plugin } from 'vite';

/**
 * Security headers for static hosts that read a `_headers` file (Netlify, Cloudflare Pages). The
 * Caddy image in this folder sets the same headers itself (Caddyfile). The page may only talk to
 * the HomeFlow app's public API; no inline scripts or styles, no framing.
 */
export function contentSecurityPolicy(appUrl: string): string {
    const app = appUrl ? new URL(appUrl).origin : '';

    return [
        "default-src 'self'",
        "script-src 'self'",
        "style-src 'self'",
        "img-src 'self' data:",
        `connect-src 'self' ${app}`.trim(),
        "form-action 'self'",
        "frame-ancestors 'none'",
        "base-uri 'self'",
        "object-src 'none'",
    ].join('; ');
}

function headersFile(appUrl: string): Plugin {
    return {
        name: 'homeflow-headers-file',
        apply: 'build',
        generateBundle() {
            this.emitFile({
                type: 'asset',
                fileName: '_headers',
                source: [
                    '/*',
                    `  Content-Security-Policy: ${contentSecurityPolicy(appUrl)}`,
                    '  X-Content-Type-Options: nosniff',
                    '  Referrer-Policy: strict-origin-when-cross-origin',
                    '  Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()',
                    '  Cross-Origin-Opener-Policy: same-origin',
                    '  Strict-Transport-Security: max-age=31536000; includeSubDomains',
                    '/assets/*',
                    '  Cache-Control: public, max-age=31536000, immutable',
                    '',
                ].join('\n'),
            });
        },
    };
}

// Static marketing site (ADR 0018). `npm run build` writes plain files to dist/, which any static
// host (or the Caddy image in this folder) can serve. No server-side code.
export default defineConfig(({ mode }) => {
    const env = loadEnv(mode, process.cwd(), 'VITE_');

    if (mode === 'production' && !env.VITE_APP_URL) {
        throw new Error('Set VITE_APP_URL (the HomeFlow app address) before building the site.');
    }

    return {
        plugins: [vue(), tailwindcss(), headersFile(env.VITE_APP_URL ?? '')],
        resolve: {
            alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) },
        },
        build: {
            // No inline scripts or styles: the Content-Security-Policy allows only 'self'.
            assetsInlineLimit: 0,
        },
    };
});
