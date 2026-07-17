// @vitest-environment jsdom

import { describe, expect, it, vi } from 'vitest';
import { KeyboardScanner } from '../KeyboardScanner';
import { ScanGuard } from '../ScanGuard';
import { applyScanToCart, undoCartScan } from '../posCart';
import { normaliseScan, ResolvedProduct } from '../types';

describe('Kobiza scanner adapters', () => {
    it('normalises rapid USB and Bluetooth keyboard-wedge scans without a focused input', async () => {
        const callback = vi.fn();
        const scanner = new KeyboardScanner();
        let time = 100;
        vi.spyOn(performance, 'now').mockImplementation(() => time += 5);
        await scanner.start(callback);
        for (const key of 'EAN1234567890') window.dispatchEvent(new KeyboardEvent('keydown', { key, bubbles: true }));
        window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
        expect(callback).toHaveBeenCalledOnce();
        expect(callback.mock.calls[0][0]).toMatchObject({ barcodeValue: 'EAN1234567890', scanSource: 'keyboard' });
        scanner.stop();
    });

    it('suppresses accidental duplicates while permitting a deliberate repeated scan', () => {
        const guard = new ScanGuard();
        const scan = normaliseScan('KBZ-001', 'code_128', 'keyboard');
        expect(guard.accept(scan, 1000)).toBe(true);
        expect(guard.accept(scan, 1100)).toBe(false);
        expect(guard.accept(scan, 1300)).toBe(true);
        const camera = normaliseScan('KBZ-001', 'code_128', 'web_camera');
        expect(guard.accept(camera, 1400)).toBe(true);
        expect(guard.accept(camera, 2500)).toBe(false);
        expect(guard.accept(camera, 3300)).toBe(true);
    });
});

describe('continuous POS scan cart behaviour', () => {
    const result: ResolvedProduct = {
        found: true,
        scan: { barcode_value: '5901234123457', barcode_format: 'ean_13', scan_source: 'web_camera', timestamp: new Date().toISOString() },
        match: {
            product: { id: 42, name: 'Kobiza Shirt', sku: 'SHIRT', type: 'physical', selling_price: '5000.00', tax_rate: '0', track_inventory: true, allow_out_of_stock: false, has_variations: true },
            variation: { id: 84, name: 'Orange / Large', sku: 'SHIRT-OL', selling_price: '5500.00' },
            location: { id: 3, name: 'Main shop' },
            stock: { quantity: 10, reserved: 1, available: 9 },
            sellable: true,
        },
    };
    const empty = () => ({ product_id: '', product_variant_id: '', quantity: '1', unit_price: '', discount: '0', tax_rate: '0', description: '' });

    it('adds the exact scanned variation and increases quantity on repeated scans', () => {
        const first = applyScanToCart([empty()], result);
        expect(first.items[0]).toMatchObject({ product_id: '42', product_variant_id: '84', quantity: '1', unit_price: '5500.00' });
        const second = applyScanToCart(first.items, result);
        expect(second.items[0].quantity).toBe('2');
        expect(undoCartScan(second.items, second.action!, empty)[0].quantity).toBe('1');
    });

    it('does not add an unavailable product', () => {
        const unavailable = { ...result, match: { ...result.match, sellable: false, stock: { quantity: 0, reserved: 0, available: 0 } } };
        const applied = applyScanToCart([empty()], unavailable);
        expect(applied.error).toContain('out of stock');
        expect(applied.items[0].product_id).toBe('');
    });
});
