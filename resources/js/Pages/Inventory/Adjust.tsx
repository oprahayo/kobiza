import InputError from '@/Components/InputError';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEvent, useMemo } from 'react';

interface Product { id: number; name: string; sku?: string | null; has_variations: boolean; variants: { id: number; name: string; sku?: string | null }[]; balances: { location_id: number; product_variant_id?: number | null; quantity: string }[] }

export default function InventoryAdjust({ products, locations, selectedProductId }: { products: Product[]; locations: { id: number; name: string }[]; selectedProductId?: number | null }) {
    const form = useForm({ product_id: selectedProductId ? String(selectedProductId) : '', product_variant_id: '', location_id: locations[0] ? String(locations[0].id) : '', adjustment_type: 'add', quantity: '', reason: '' });
    const product = useMemo(() => products.find((item) => item.id === Number(form.data.product_id)), [products, form.data.product_id]);
    const current = product?.balances.find((balance) => balance.location_id === Number(form.data.location_id) && (balance.product_variant_id ?? null) === (form.data.product_variant_id ? Number(form.data.product_variant_id) : null));
    const preview = (() => { const before = Number(current?.quantity ?? 0); const amount = Number(form.data.quantity || 0); if (form.data.adjustment_type === 'replace') return amount; if (['deduct', 'damage', 'loss'].includes(form.data.adjustment_type)) return before - amount; return before + amount; })();
    const submit = (event: FormEvent) => { event.preventDefault(); form.post(route('inventory.adjust.store')); };

    return (
        <AuthenticatedLayout>
            <Head title="Adjust stock" />
            <div className="px-4 py-7 sm:px-6 lg:px-8 lg:py-8"><div className="mx-auto max-w-3xl"><Link href={route('inventory.index')} className="text-sm font-semibold text-[#D94E00]">← Inventory</Link><h1 className="mt-2 text-2xl font-semibold tracking-[-0.03em] text-[#040B26] sm:text-3xl">Adjust stock</h1><p className="mt-2 text-sm text-slate-500">Every change requires a reason and becomes part of the permanent movement history.</p>
                <form onSubmit={submit} className="mt-7 rounded-3xl border border-slate-200 bg-white p-5 shadow-sm sm:p-7">
                    <div className="grid gap-5 sm:grid-cols-2">
                        <Field label="Product" error={form.errors.product_id} wide><select value={form.data.product_id} onChange={(e) => form.setData({ ...form.data, product_id: e.target.value, product_variant_id: '' })} className="input"><option value="">Choose product</option>{products.map((item) => <option key={item.id} value={item.id}>{item.name}{item.sku ? ` · ${item.sku}` : ''}</option>)}</select></Field>
                        {product?.has_variations && <Field label="Variation" error={form.errors.product_variant_id} wide><select value={form.data.product_variant_id} onChange={(e) => form.setData('product_variant_id', e.target.value)} className="input"><option value="">Choose variation</option>{product.variants.map((variant) => <option key={variant.id} value={variant.id}>{variant.name}{variant.sku ? ` · ${variant.sku}` : ''}</option>)}</select></Field>}
                        <Field label="Location" error={form.errors.location_id}><select value={form.data.location_id} onChange={(e) => form.setData('location_id', e.target.value)} className="input">{locations.map((location) => <option key={location.id} value={location.id}>{location.name}</option>)}</select></Field>
                        <Field label="Adjustment" error={form.errors.adjustment_type}><select value={form.data.adjustment_type} onChange={(e) => form.setData('adjustment_type', e.target.value)} className="input"><option value="add">Add stock</option><option value="deduct">Deduct stock</option><option value="replace">Replace current quantity</option><option value="supplier_restock">Supplier restock</option><option value="return">Customer return</option><option value="damage">Record damage</option><option value="loss">Record loss</option></select></Field>
                        <Field label={form.data.adjustment_type === 'replace' ? 'New quantity' : 'Quantity'} error={form.errors.quantity}><input type="number" inputMode="decimal" min="0" step="0.001" value={form.data.quantity} onChange={(e) => form.setData('quantity', e.target.value)} className="input" placeholder="0" /></Field>
                        <div className="rounded-2xl bg-[#FFF8F3] p-4"><p className="text-xs font-medium text-[#C84600]">Stock preview</p><div className="mt-2 flex items-center gap-3 text-lg font-semibold text-[#040B26]"><span>{Number(current?.quantity ?? 0).toLocaleString()}</span><span className="text-slate-300">→</span><span className={preview < 0 ? 'text-rose-600' : 'text-[#D94E00]'}>{preview.toLocaleString()}</span></div>{preview < 0 && <p className="mt-2 text-xs font-medium text-rose-600">Stock cannot become negative.</p>}</div>
                        <Field label="Reason" error={form.errors.reason} wide><textarea rows={4} value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} className="input" placeholder="Explain why this stock is changing" /></Field>
                    </div>
                    <div className="mt-6 flex items-center justify-end gap-2 border-t border-slate-100 pt-5"><Link href={route('inventory.index')} className="rounded-xl px-4 py-3 text-sm font-semibold text-slate-600">Cancel</Link><button disabled={form.processing || preview < 0} className="rounded-xl bg-[#FE6207] px-5 py-3 text-sm font-semibold text-white disabled:opacity-50">{form.processing ? 'Recording…' : 'Record adjustment'}</button></div>
                </form></div></div>
        </AuthenticatedLayout>
    );
}

function Field({ label, error, wide = false, children }: { label: string; error?: string; wide?: boolean; children: React.ReactNode }) { return <label className={wide ? 'sm:col-span-2' : ''}><span className="text-sm font-medium text-slate-700">{label}</span><div className="mt-2">{children}</div><InputError message={error} className="mt-1.5" /></label>; }
