import { copyFile, mkdir } from 'node:fs/promises';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const vendorDir = resolve(root, 'public/assets/vendor/sweetalert2');

await mkdir(vendorDir, { recursive: true });
await copyFile(
    resolve(root, 'node_modules/sweetalert2/dist/sweetalert2.all.min.js'),
    resolve(vendorDir, 'sweetalert2.all.min.js'),
);
await copyFile(
    resolve(root, 'node_modules/sweetalert2/dist/sweetalert2.min.css'),
    resolve(vendorDir, 'sweetalert2.min.css'),
);

console.log('Vendor assets copied to public/assets/vendor');
