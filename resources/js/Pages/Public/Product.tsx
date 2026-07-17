import InputError from '@/Components/InputError';
import PublicLayout from '@/Layouts/PublicLayout';
import { Link, useForm } from '@inertiajs/react';
import { FormEvent, useMemo, useState } from 'react';

export default function PublicProduct({ store, product, related, cartCount }: any) {
    const form = useForm({ variant_id: product.variants[0]?.id ? String(product.variants[0].id) : '', quantity: '1', notes: '' });
    const alert = useForm({ product_variant_id: product.variants[0]?.id ? String(product.variants[0].id) : '', alert_type: availableAlertType(product.available), email: '', phone: '', target_price: '' });
    const [activeImage, setActiveImage] = useState(product.images[0]?.url || null);
    const variant = useMemo(() => product.variants.find((item: any) => item.id === Number(form.data.variant_id)), [product.variants, form.data.variant_id]);
    const price = variant?.price ?? product.price;
    const available = variant ? Number(variant.available) : Number(product.available);
    const money = (value: string) => new Intl.NumberFormat('en-NG', { style: 'currency', currency: store.currency }).format(Number(value));
    const submit = (event: FormEvent) => { event.preventDefault(); form.post(route('public.products.cart', product.token), { preserveScroll: true }); };
    const saveAlert = (event: FormEvent) => { event.preventDefault(); alert.post(route('public.products.alerts.store', product.token), { preserveScroll: true }); };
    const quantity = (change: number) => form.setData('quantity', String(Math.max(1, Math.min(available >= 999999 ? 9999 : available, Number(form.data.quantity) + change))));
    const whatsapp = store.whatsapp ? `https://wa.me/${store.whatsapp.replace(/\D/g, '')}?text=${encodeURIComponent(`Hello, I am interested in ${product.name}: ${location.href}`)}` : null;

    return <PublicLayout title={product.name} store={store} cartCount={cartCount}>
        <section className="mx-auto grid max-w-6xl gap-8 px-4 py-8 sm:px-6 lg:grid-cols-2 lg:py-12">
            <div>
                <div className="aspect-square overflow-hidden rounded-3xl bg-[#FFF1E8]">{activeImage ? <img src={activeImage} alt={product.name} className="h-full w-full object-cover" /> : <div className="flex h-full items-center justify-center text-7xl text-[#FE851D]">◇</div>}</div>
                {product.images.length > 1 && <div className="mt-3 flex gap-2 overflow-x-auto">{product.images.map((image: any) => <button key={image.url} onClick={() => setActiveImage(image.url)} className={`h-16 w-16 shrink-0 overflow-hidden rounded-xl border-2 ${activeImage === image.url ? 'border-[#FE6207]' : 'border-transparent'}`}><img src={image.url} alt="" className="h-full w-full object-cover" /></button>)}</div>}
            </div>
            <div className="lg:py-6">
                <p className="text-sm font-semibold text-[#D94E00]">{product.category || (product.type === 'service' ? 'SERVICE' : 'PRODUCT')}</p>
                <h1 className="mt-3 text-3xl font-semibold tracking-[-0.04em] text-[#040B26] sm:text-4xl">{product.name}</h1>
                <div className="mt-4 flex items-baseline gap-3"><p className="text-2xl font-semibold text-[#FE6207]">{money(price)}</p>{product.compare_price && Number(product.compare_price) > Number(price) && <s className="text-slate-400">{money(product.compare_price)}</s>}</div>
                <p className="mt-5 leading-7 text-slate-600">{product.description || product.short_description || 'Contact the merchant if you need more information about this item.'}</p>
                <form onSubmit={submit} className="mt-8 rounded-3xl border border-slate-200 bg-white p-5 shadow-sm">
                    {product.variants.length > 0 && <label><span className="text-sm font-semibold text-slate-700">Choose option</span><select value={form.data.variant_id} onChange={(e) => form.setData('variant_id', e.target.value)} className="input mt-2">{product.variants.map((item: any) => <option key={item.id} value={item.id} disabled={Number(item.available) <= 0}>{item.name} · {money(item.price)}{Number(item.available) <= 0 ? ' — unavailable' : ''}</option>)}</select><InputError message={form.errors.variant_id} className="mt-1" /></label>}
                    <label className="mt-4 block"><span className="text-sm font-semibold text-slate-700">Quantity</span><div className="mt-2 flex items-center gap-2"><button type="button" onClick={() => quantity(-1)} className="h-11 w-11 rounded-xl border border-slate-200">−</button><input type="number" min="1" max={available >= 999999 ? 9999 : Math.max(1, available)} value={form.data.quantity} onChange={(e) => form.setData('quantity', e.target.value)} className="input max-w-20 text-center" /><button type="button" onClick={() => quantity(1)} className="h-11 w-11 rounded-xl border border-slate-200">+</button></div><InputError message={form.errors.quantity} className="mt-1" /></label>
                    {store.service_point && <label className="mt-4 block"><span className="text-sm font-semibold text-slate-700">Special request (optional)</span><textarea value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} className="input mt-2 min-h-20" placeholder="No ice, no onions, medium rare…" /><InputError message={form.errors.notes} /></label>}
                    <p className={`mt-4 text-sm font-semibold ${available > 0 ? 'text-emerald-600' : 'text-rose-600'}`}>{available > 0 ? (available >= 999999 ? 'Available' : `${available.toLocaleString()} available`) : 'Currently unavailable'}</p>
                    <button disabled={form.processing || available <= 0 || store.status !== 'published'} className="sticky bottom-20 mt-5 w-full rounded-xl bg-[#FE6207] px-5 py-3.5 text-sm font-semibold text-white disabled:bg-slate-300 sm:static">{form.processing ? 'Adding…' : store.status === 'published' ? 'Add to cart' : 'Store temporarily closed'}</button>
                    {whatsapp && <a href={whatsapp} target="_blank" className="mt-3 block w-full rounded-xl bg-emerald-50 px-5 py-3 text-center text-sm font-semibold text-emerald-700">Ask on WhatsApp</a>}
                </form>
                <form onSubmit={saveAlert} className="mt-4 rounded-2xl border border-slate-200 bg-white p-4"><p className="text-sm font-semibold text-[#040B26]">Product alert</p><p className="mt-1 text-xs text-slate-500">Ask this store to notify you once when this option is restocked or reaches your target price.</p><div className="mt-3 grid gap-3 sm:grid-cols-2">{product.variants.length>0&&<Field label="Option"><select className="input" value={alert.data.product_variant_id} onChange={e=>alert.setData('product_variant_id',e.target.value)}>{product.variants.map((x:any)=><option key={x.id} value={x.id}>{x.name}</option>)}</select></Field>}<Field label="Alert"><select className="input" value={alert.data.alert_type} onChange={e=>alert.setData('alert_type',e.target.value as 'restock'|'price_drop')}><option value="restock">Back in stock</option><option value="price_drop">Target price</option></select></Field>{alert.data.alert_type==='price_drop'&&<Field label="Target price"><input className="input" type="number" min="0" value={alert.data.target_price} onChange={e=>alert.setData('target_price',e.target.value)}/></Field>}<Field label="Email"><input className="input" type="email" value={alert.data.email} onChange={e=>alert.setData('email',e.target.value)}/></Field><Field label="Phone (instead of email)"><input className="input" value={alert.data.phone} onChange={e=>alert.setData('phone',e.target.value)}/></Field></div>{Object.values(alert.errors)[0]&&<p className="mt-2 text-xs text-rose-700">{String(Object.values(alert.errors)[0])}</p>}<button disabled={alert.processing} className="mt-3 rounded-xl border border-[#FE6207] px-4 py-2 text-xs font-semibold text-[#D94E00]">{alert.processing?'Saving…':'Save alert'}</button></form>
            </div>
        </section>
        {related.length > 0 && <section className="mx-auto max-w-6xl px-4 pb-10 sm:px-6"><h2 className="text-xl font-semibold text-[#040B26]">You may also like</h2><div className="mt-4 grid grid-cols-2 gap-4 md:grid-cols-4">{related.map((item: any) => <Link key={item.token} href={route('public.products.show', item.token)} className="overflow-hidden rounded-2xl border border-slate-200 bg-white"><div className="aspect-square bg-[#FFF1E8]">{item.image_url && <img loading="lazy" src={item.image_url} className="h-full w-full object-cover" alt="" />}</div><div className="p-3"><p className="line-clamp-2 text-sm font-semibold">{item.name}</p><p className="mt-2 text-sm font-semibold text-[#D94E00]">{money(item.price)}</p></div></Link>)}</div></section>}
    </PublicLayout>;
}

function availableAlertType(available: unknown): 'restock'|'price_drop' { return Number(available)>0?'price_drop':'restock'; }
function Field({label,children}:any){return <label className="block"><span className="mb-1 block text-xs font-semibold text-slate-600">{label}</span>{children}</label>}
