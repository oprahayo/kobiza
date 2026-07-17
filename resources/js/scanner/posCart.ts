import { ResolvedProduct } from './types';

export interface ScannableCartItem {
    product_id: string;
    product_variant_id: string;
    quantity: string;
    unit_price: string;
    discount: string;
    tax_rate: string;
    description: string;
}

export interface ScanCartAction {
    name: string;
    index: number;
    previousQuantity: string;
    added: boolean;
}

export function applyScanToCart(items: ScannableCartItem[], result: ResolvedProduct): { items: ScannableCartItem[]; action?: ScanCartAction; error?: string } {
    const match = result.match;
    if (!match.sellable) return { items, error: `${match.product.name} is out of stock at ${match.location.name}. It was not added.` };
    if (match.product.has_variations && !match.variation) return { items, error: `Scan the exact variation barcode for ${match.product.name}.` };

    const productId = String(match.product.id);
    const variantId = match.variation ? String(match.variation.id) : '';
    const name = match.variation ? `${match.product.name} · ${match.variation.name}` : match.product.name;
    const existing = items.findIndex((item) => item.product_id === productId && item.product_variant_id === variantId);

    if (existing >= 0) {
        const previousQuantity = items[existing].quantity;
        return {
            items: items.map((item, index) => index === existing ? { ...item, quantity: String(Number(previousQuantity) + 1) } : item),
            action: { name, index: existing, previousQuantity, added: false },
        };
    }

    const newItem: ScannableCartItem = {
        product_id: productId,
        product_variant_id: variantId,
        quantity: '1',
        unit_price: match.variation?.selling_price ?? match.product.selling_price,
        discount: '0',
        tax_rate: match.product.tax_rate ?? '0',
        description: '',
    };
    const empty = items.findIndex((item) => !item.product_id);
    if (empty >= 0) return { items: items.map((item, index) => index === empty ? newItem : item), action: { name, index: empty, previousQuantity: '0', added: true } };
    return { items: [...items, newItem], action: { name, index: items.length, previousQuantity: '0', added: true } };
}

export function undoCartScan(items: ScannableCartItem[], action: ScanCartAction, emptyItem: () => ScannableCartItem): ScannableCartItem[] {
    if (!action.added) return items.map((item, index) => index === action.index ? { ...item, quantity: action.previousQuantity } : item);
    const remaining = items.filter((_, index) => index !== action.index);
    return remaining.length ? remaining : [emptyItem()];
}
