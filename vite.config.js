import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import { execSync } from 'node:child_process';

// The release this build comes from, read from git so it never needs editing by hand:
// "v3.0.0.0" on a tagged commit, "v3.0.0.0+3" three commits past it, "dev" without git.
function gitVersion() {
    try {
        const described = execSync('git describe --tags --long', { stdio: ['ignore', 'pipe', 'ignore'] })
            .toString()
            .trim();
        const [, tag, ahead, hash] = described.match(/^(.*)-(\d+)-g([0-9a-f]+)$/) ?? [];

        if (!tag) {
            return { label: 'dev', commit: null };
        }

        return { label: ahead === '0' ? tag : `${tag}+${ahead}`, commit: hash };
    } catch {
        return { label: 'dev', commit: null };
    }
}

// Writes public/build/version.json, which deploys with the build; app_version() reads it.
function versionFile() {
    return {
        name: 'watchtowerx-version-file',
        apply: 'build',
        generateBundle() {
            const { label, commit } = gitVersion();

            this.emitFile({
                type: 'asset',
                fileName: 'version.json',
                source: JSON.stringify({ version: label, commit, built_at: new Date().toISOString() }, null, 4) + '\n',
            });
        },
    };
}

export default defineConfig({
    plugins: [
        versionFile(),
        laravel({
            input: 'resources/js/app.js',
            refresh: true,
        }),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
    ],
});
