import { copyFile, mkdir } from 'node:fs/promises';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');

const targets = [
    {
        dir: 'public/assets/vendor/sweetalert2',
        files: [
            ['node_modules/sweetalert2/dist/sweetalert2.all.min.js', 'sweetalert2.all.min.js'],
            ['node_modules/sweetalert2/dist/sweetalert2.min.css', 'sweetalert2.min.css'],
        ],
    },
    {
        dir: 'public/assets/vendor/docx-preview',
        files: [
            ['node_modules/jszip/dist/jszip.min.js', 'jszip.min.js'],
            ['node_modules/docx-preview/dist/docx-preview.min.js', 'docx-preview.min.js'],
        ],
    },
    {
        dir: 'public/assets/vendor/marked',
        files: [
            ['node_modules/marked/lib/marked.umd.js', 'marked.umd.js'],
        ],
    },
    {
        dir: 'public/assets/vendor/dompurify',
        files: [
            ['node_modules/dompurify/dist/purify.min.js', 'purify.min.js'],
        ],
    },
    {
        dir: 'public/assets/vendor/pptx-preview',
        files: [
            ['node_modules/pptx-preview/dist/pptx-preview.umd.js', 'pptx-preview.umd.js'],
        ],
    },
];

for (const target of targets) {
    const vendorDir = resolve(root, target.dir);
    await mkdir(vendorDir, { recursive: true });

    for (const [from, to] of target.files) {
        await copyFile(resolve(root, from), resolve(vendorDir, to));
    }
}

console.log('Vendor assets copied to public/assets/vendor');
