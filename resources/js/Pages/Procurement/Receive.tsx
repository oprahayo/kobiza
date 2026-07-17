import ScanEngine from '@/Components/ScanEngine';
import SearchableSelect from '@/Components/SearchableSelect';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { ResolvedProduct } from '@/scanner/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEvent, useState } from 'react';

const blank = () => ({ purchase_order_item_id: '', product_id: '', product_variant_id: '', substitute_product_id: '', substitute_variant_id: '', received_now: 1, damaged_quantity: 0, rejected_quantity: 0, unit_cost: 0 });

export default function Receive({ order, suppliers, locations, products, businessId }: any) {
    const [last, setLast] = useState<string | null>(null);
    const initial = order?.items.map((item: any) => ({ purchase_order_item_id: item.id, product_id: item.product_id, product_variant_id: item.product_variant_id || '', substitute_product_id: '', substitute_variant_id: '', received_now: Math.max(0, Number(item.ordered_quantity) - Number(item.received_quantity)), damaged_quantity: 0, rejected_quantity: 0, unit_cost: item.unit_cost })) ?? [blank()];
    const form = useForm<any>({ purchase_order_token: order?.public_token ?? '', supplier_id: order?.supplier_id ?? '', location_id: String(order?.location_id ?? locations[0]?.id ?? ''), idempotency_key: crypto.randomUUID(), excess_confirmed: false, create_bill: false, due_date: '', notes: '', items: initial });
    const update = (index: number, changes: any) => form.setData('items', form.data.items.map((item: any, itemIndex: number) => index === itemIndex ? { ...item, ...changes } : item));
    const addScan = (result: ResolvedProduct) => {
        const product = result.match.product; const variation = result.match.variation;
        const index = form.data.items.findIndex((item: any) => String(item.product_id) === String(product.id) && String(item.product_variant_id || '') === String(variation?.id || ''));
        if (index >= 0) update(index, { received_now: Number(form.data.items[index].received_now) + 1 });
        else form.setData('items', [...form.data.items, { ...blank(), product_id: product.id, product_variant_id: variation?.id ?? '', unit_cost: products.find((item: any) => item.id === product.id)?.last_purchase_cost ?? 0 }]);
        setLast(`${product.name}${variation ? ` · ${variation.name}` : ''}`);
    };
    const undo = () => {
        if (!last) return;
        const reversed = [...form.data.items].reverse().findIndex((item: any) => Number(item.received_now) > 0);
        if (reversed >= 0) { const index = form.data.items.length - 1 - reversed; update(index, { received_now: Math.max(0, Number(form.data.items[index].received_now) - 1) }); }
        setLast(null);
    };
    const submit = (event: FormEvent) => { event.preventDefault(); form.post(route('procurement.receive.store')); };

    return <AuthenticatedLayout><Head title="Receive stock" /><form onSubmit={submit} className="merchant-page">
        <div className="flex flex-wrap items-end justify-between gap-3"><div><Link href={order ? route('procurement.purchase-orders.show', order.public_token) : route('procurement.index')} className="text-xs font-semibold text-[#D94E00]">← {order ? order.purchase_order_number : 'Procurement'}</Link><h1 className="mt-1">Receive stock</h1><p className="page-subtitle">{order ? `Against ${order.purchase_order_number} from ${order.supplier.name}` : 'Receive a delivery without a purchase order.'}</p></div><button className="primary-button" disabled={form.processing}>Complete receiving</button></div>
        <div className="mt-4"><ScanEngine businessId={businessId} locationId={Number(form.data.location_id)} mode="receiving" continuous onResolved={addScan} onUndo={undo} lastScanned={last} /></div>
        {Object.values(form.errors)[0] && <p className="mt-3 rounded-xl bg-rose-50 p-3 text-sm text-rose-700">{String(Object.values(form.errors)[0])}</p>}
        <section className="compact-panel mt-4 p-4"><div className="grid gap-3 sm:grid-cols-3">{!order && <label><span className="field-label">Supplier</span><SearchableSelect value={String(form.data.supplier_id)} options={suppliers.map((item: any) => ({ id: item.id, label: item.name, description: item.phone }))} placeholder="Search supplier" onChange={(value) => form.setData('supplier_id', value)} /></label>}<label><span className="field-label">Receiving location</span><select className="input mt-1" value={form.data.location_id} onChange={(event) => form.setData('location_id', event.target.value)}>{locations.map((item: any) => <option key={item.id} value={item.id}>{item.name}</option>)}</select></label></div></section>
        <section className="compact-panel mt-4"><div className="compact-panel-header"><h2>Delivery quantities</h2>{!order && <button type="button" onClick={() => form.setData('items', [...form.data.items, blank()])} className="text-xs font-semibold text-[#D94E00]">＋ Add item</button>}</div><div className="divide-y divide-slate-100">{form.data.items.map((item: any, index: number) => {
            const product = products.find((candidate: any) => String(candidate.id) === String(item.product_id));
            const poItem = order?.items.find((candidate: any) => String(candidate.id) === String(item.purchase_order_item_id));
            const substitute = products.find((candidate: any) => String(candidate.id) === String(item.substitute_product_id));
            return <div key={index} className="p-4"><div className="grid gap-2 sm:grid-cols-[2fr_repeat(4,1fr)_auto]">{order ? <div><p className="text-sm font-semibold">{poItem?.item_name}</p><p className="text-xs text-slate-400">Ordered {Number(poItem?.ordered_quantity)} · Previously {Number(poItem?.received_quantity)} · Remaining {Math.max(0, Number(poItem?.ordered_quantity) - Number(poItem?.received_quantity))}</p></div> : <SearchableSelect value={String(item.product_id)} options={products.map((candidate: any) => ({ id: candidate.id, label: candidate.name, description: candidate.sku }))} placeholder="Search product" onChange={(value) => { const selected = products.find((candidate: any) => String(candidate.id) === value); update(index, { product_id: value, product_variant_id: '', unit_cost: selected?.last_purchase_cost ?? selected?.cost_price ?? 0 }); }} />}<Num label="Received now" value={item.received_now} onChange={(value: any) => update(index, { received_now: value })} /><Num label="Damaged" value={item.damaged_quantity} onChange={(value: any) => update(index, { damaged_quantity: value })} /><Num label="Rejected" value={item.rejected_quantity} onChange={(value: any) => update(index, { rejected_quantity: value })} /><Num label="Unit cost" value={item.unit_cost} step="0.01" onChange={(value: any) => update(index, { unit_cost: value })} />{!order && <button type="button" onClick={() => form.setData('items', form.data.items.filter((_: any, itemIndex: number) => itemIndex !== index))} className="text-rose-600">×</button>}</div>
                {product?.has_variations && !order && <select className="input mt-2 max-w-xs" value={item.product_variant_id} onChange={(event) => update(index, { product_variant_id: event.target.value })}><option value="">Choose variation</option>{product.variants.map((variation: any) => <option key={variation.id} value={variation.id}>{variation.name}</option>)}</select>}
                <details className="mt-2"><summary className="cursor-pointer text-xs font-semibold text-slate-500">Substitute item</summary><div className="mt-2 grid max-w-2xl gap-2 sm:grid-cols-2"><select className="input" value={item.substitute_product_id} onChange={(event) => update(index, { substitute_product_id: event.target.value, substitute_variant_id: '' })}><option value="">No substitute</option>{products.map((candidate: any) => <option key={candidate.id} value={candidate.id}>{candidate.name}</option>)}</select>{substitute?.has_variations && <select className="input" value={item.substitute_variant_id} onChange={(event) => update(index, { substitute_variant_id: event.target.value })}><option value="">Choose substitute variation</option>{substitute.variants.map((variation: any) => <option key={variation.id} value={variation.id}>{variation.name}</option>)}</select>}</div></details>
            </div>;
        })}</div><div className="grid gap-2 border-t border-slate-100 p-4 sm:grid-cols-3"><label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.data.excess_confirmed} onChange={(event) => form.setData('excess_confirmed', event.target.checked)} /> Allow confirmed excess delivery</label><label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.data.create_bill} onChange={(event) => form.setData('create_bill', event.target.checked)} /> Create draft supplier bill</label>{form.data.create_bill && <input className="input" type="date" value={form.data.due_date} onChange={(event) => form.setData('due_date', event.target.value)} />}</div></section>
        <div className="sticky bottom-16 mt-4 flex justify-end rounded-2xl border bg-white p-3 shadow-lg lg:bottom-3"><button className="primary-button">Complete receiving</button></div>
    </form></AuthenticatedLayout>;
}

function Num({ label, value, onChange, step = '0.001' }: any) { return <label><span className="text-[10px] text-slate-400">{label}</span><input aria-label={label} className="input mt-1" type="number" min="0" step={step} value={value} onChange={(event) => onChange(event.target.value)} /></label>; }
