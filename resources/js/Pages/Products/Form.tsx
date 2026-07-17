import InputError from '@/Components/InputError';
import FormStatus from '@/Components/FormStatus';
import SearchableSelect from '@/Components/SearchableSelect';
import BarcodeCameraScanner from '@/Components/BarcodeCameraScanner';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { FormEvent, ReactNode, useEffect, useMemo, useState } from 'react';

interface OptionValue { option: string; value: string }
interface VariantForm {
    id?: number;
    name: string;
    selling_price: string;
    cost_price: string;
    sku: string;
    barcode: string;
    barcode_type: string;
    weight: string;
    stock: string;
    option_values: OptionValue[];
}
interface ExistingProduct {
    id: number;
    type: string;
    inventory_type?: string;
    storage_area?: string | null;
    name: string;
    category_id?: number | null;
    preparation_station_id?: number | null;
    selling_price: string;
    short_description?: string | null;
    description?: string | null;
    cost_price?: string | null;
    compare_at_price?: string | null;
    sku?: string | null;
    barcode?: string | null;
    barcode_type?: string | null;
    unit: string;
    weight?: string | null;
    tax_rate?: string | null;
    low_stock_threshold: string;
    track_inventory: boolean;
    allow_out_of_stock: boolean;
    store_visible: boolean;
    has_variations: boolean;
    status: string;
    images: { id: number; url: string; alt_text?: string | null }[];
    variants: {
        id: number;
        name: string;
        selling_price?: string | null;
        cost_price?: string | null;
        sku?: string | null;
        barcode?: string | null;
        barcode_type?: string | null;
        weight?: string | null;
        option_values: { value: string; option: { name: string } }[];
    }[];
    inventory_balances: { quantity: string }[];
}

interface ProductPreset {
    label: string;
    categories: string[];
    units: string[];
    hospitality: boolean;
    defaults: { tax_rate: number; track_inventory: boolean };
}

interface RecentSelections {
    categories: number[];
    units: string[];
}

const emptyVariant = (): VariantForm => ({ name: '', selling_price: '', cost_price: '', sku: '', barcode: '', barcode_type: 'code128', weight: '', stock: '0', option_values: [{ option: 'Size', value: '' }] });

export default function ProductForm({ product, categories, locations, currency, scannedCode, preset, recentSelections, stations }: { product: ExistingProduct | null; categories: { id: number; name: string }[]; locations: { id: number; name: string }[]; currency: string; scannedCode?: { value: string; format: string } | null; preset: ProductPreset; recentSelections: RecentSelections; stations: { id: number; name: string }[] }) {
    const editing = Boolean(product);
    const [moreOpen, setMoreOpen] = useState(editing);
    const [categoryList, setCategoryList] = useState(categories);
    const [quickCategory, setQuickCategory] = useState(false);
    const [newCategory, setNewCategory] = useState('');
    const [online, setOnline] = useState(typeof navigator === 'undefined' ? true : navigator.onLine);
    const [saved, setSaved] = useState(true);
    const [scannerOpen, setScannerOpen] = useState(false);
    const draftKey = 'kobiza.product.draft';
    const form = useForm({
        type: product?.type ?? 'physical',
        inventory_type: product?.inventory_type ?? 'resale_product',
        storage_area: product?.storage_area ?? '',
        name: product?.name ?? '',
        images: [] as File[],
        category_id: product?.category_id ? String(product.category_id) : '',
        preparation_station_id: product?.preparation_station_id ? String(product.preparation_station_id) : '',
        selling_price: product?.selling_price ?? '',
        initial_stock: '0',
        location_id: locations[0] ? String(locations[0].id) : '',
        store_visible: product?.store_visible ?? true,
        status: product?.status ?? 'active',
        short_description: product?.short_description ?? '',
        description: product?.description ?? '',
        cost_price: product?.cost_price ?? '',
        compare_at_price: product?.compare_at_price ?? '',
        sku: product?.sku ?? '',
        barcode: scannedCode?.value ?? product?.barcode ?? '',
        barcode_type: scannedCode?.format ?? product?.barcode_type ?? 'code128',
        unit: product?.unit ?? recentSelections.units[0] ?? preset.units[0] ?? 'piece',
        weight: product?.weight ?? '',
        tax_rate: product?.tax_rate ?? String(preset.defaults.tax_rate ?? ''),
        low_stock_threshold: product?.low_stock_threshold ?? '5',
        track_inventory: product?.track_inventory ?? preset.defaults.track_inventory,
        allow_out_of_stock: product?.allow_out_of_stock ?? false,
        has_variations: product?.has_variations ?? false,
        variants: product?.variants.map((variant): VariantForm => ({
            id: variant.id,
            name: variant.name,
            selling_price: variant.selling_price ?? '',
            cost_price: variant.cost_price ?? '',
            sku: variant.sku ?? '',
            barcode: variant.barcode ?? '',
            barcode_type: variant.barcode_type ?? 'code128',
            weight: variant.weight ?? '',
            stock: '0',
            option_values: variant.option_values.map((value) => ({ option: value.option.name, value: value.value })),
        })) ?? [],
    });
    const selectedImages = useMemo(() => form.data.images.map((file) => ({ file, url: URL.createObjectURL(file) })), [form.data.images]);
    const unitOptions = useMemo(() => Array.from(new Set([...recentSelections.units, ...preset.units, 'piece', 'pack', 'box', 'kg', 'g', 'litre', 'bottle', 'plate', 'portion', 'cup', 'glass', 'service', 'hour'])), [preset.units, recentSelections.units]);
    const suggestedCategories = useMemo(() => [...categoryList].sort((a, b) => {
        const aIndex = recentSelections.categories.indexOf(a.id);
        const bIndex = recentSelections.categories.indexOf(b.id);
        return (aIndex < 0 ? 999 : aIndex) - (bIndex < 0 ? 999 : bIndex);
    }).slice(0, 6), [categoryList, recentSelections.categories]);
    const currentStock = product?.inventory_balances.reduce((total, item) => total + Number(item.quantity), 0) ?? 0;
    useEffect(() => { if (!editing) { const draft = window.localStorage.getItem(draftKey); if (draft) form.setData({ ...form.data, ...JSON.parse(draft), barcode: scannedCode?.value ?? JSON.parse(draft).barcode ?? '', barcode_type: scannedCode?.format ?? JSON.parse(draft).barcode_type ?? 'code128', images: [] }); } }, []);
    useEffect(() => { const update = () => setOnline(navigator.onLine); window.addEventListener('online', update); window.addEventListener('offline', update); return () => { window.removeEventListener('online', update); window.removeEventListener('offline', update); }; }, []);
    useEffect(() => { if (editing) return; setSaved(false); const timer = window.setTimeout(() => { window.localStorage.setItem(draftKey, JSON.stringify({ ...form.data, images: [] })); setSaved(true); }, 600); return () => window.clearTimeout(timer); }, [form.data, editing]);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(editing ? route('products.update', product!.id) : route('products.store'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => window.localStorage.removeItem(draftKey),
        });
    };
    const createCategory = async () => { const response = await fetch(route('quick.categories.store'), { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '' }, body: JSON.stringify({ name: newCategory }) }); const payload = await response.json(); if (response.ok) { setCategoryList([...categoryList, payload.category]); form.setData('category_id', String(payload.category.id)); setNewCategory(''); setQuickCategory(false); } };
    const toggleVariations = (checked: boolean) => form.setData({ ...form.data, has_variations: checked, variants: checked && form.data.variants.length === 0 ? [emptyVariant()] : form.data.variants });
    const updateVariant = (index: number, changes: Partial<VariantForm>) => form.setData('variants', form.data.variants.map((variant, variantIndex) => variantIndex === index ? { ...variant, ...changes } : variant));
    const removeVariant = (index: number) => form.setData('variants', form.data.variants.filter((_, variantIndex) => variantIndex !== index));

    return (
        <AuthenticatedLayout>
            <Head title={editing ? `Edit ${product!.name}` : 'Add product'} />
            <form onSubmit={submit} data-tour="add-product" className="px-4 py-5 sm:px-5 lg:px-6 lg:py-5">
                <div className="mx-auto max-w-5xl">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div><Link href={route('products.index')} className="text-sm font-semibold text-[#D94E00]">← Products</Link><h1 className="mt-2 text-2xl font-semibold tracking-[-0.03em] text-[#040B26] sm:text-3xl">{editing ? 'Edit product' : 'Add a product'}</h1><p className="mt-2 text-sm text-slate-500">Image, name, price, stock and category are enough. Kobiza creates the SKU, barcode, QR code and public link.</p>{!editing && <div className="mt-2"><FormStatus online={online} saved={saved} /></div>}</div>
                        <div className="flex gap-2"><Link href={editing ? route('products.show', product!.id) : route('products.index')} className="inline-flex min-h-11 items-center rounded-xl border border-slate-200 bg-white px-4 text-sm font-semibold text-slate-700">Cancel</Link><button disabled={form.processing || !online} className="inline-flex min-h-11 items-center rounded-xl bg-[#FE6207] px-5 text-sm font-semibold text-white shadow-sm disabled:opacity-50">{form.processing ? 'Saving…' : editing ? 'Save changes' : 'Save product'}</button></div>
                    </div>

                    {Object.keys(form.errors).length > 0 && <div className="mt-6 rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-700"><p className="font-semibold">Please check the highlighted product details.</p><p className="mt-1">{Object.values(form.errors)[0]}</p></div>}

                    <div className="mt-7 grid gap-5 lg:grid-cols-[minmax(0,1fr)_310px]">
                        <div className="space-y-5">
                            <Card title="Product essentials" description="Only the details needed to start selling.">
                                <div className="grid gap-5 sm:grid-cols-2">
                                    <Field label="Product name" error={form.errors.name} wide><input value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} className="input" placeholder="e.g. Classic cotton shirt" autoFocus /></Field>
                                    <Field label={`Selling price (${currency})`} error={form.errors.selling_price}><input type="number" inputMode="decimal" min="0" step="0.01" value={form.data.selling_price} onChange={(e) => form.setData('selling_price', e.target.value)} className="input" placeholder="0.00" /></Field>
                                    <Field label="Category" error={form.errors.category_id}><SearchableSelect value={form.data.category_id} options={categoryList.map((category) => ({ id: category.id, label: category.name }))} placeholder="Search category" onChange={(value) => form.setData('category_id', value)} onAdd={() => setQuickCategory(!quickCategory)} addLabel="Create category" /><div className="mt-2 flex flex-wrap gap-1.5">{suggestedCategories.map((category) => <button key={category.id} type="button" onClick={() => form.setData('category_id', String(category.id))} className={`rounded-full border px-2.5 py-1 text-[11px] font-semibold ${form.data.category_id === String(category.id) ? 'border-[#FE6207] bg-[#FFF1E8] text-[#C84600]' : 'border-slate-200 text-slate-500'}`}>{category.name}</button>)}</div>{quickCategory && <div className="mt-2 flex gap-2"><input value={newCategory} onChange={(e) => setNewCategory(e.target.value)} className="input" placeholder="Category name" /><button type="button" onClick={createCategory} className="rounded-xl bg-[#040B26] px-3 text-xs font-semibold text-white">Add</button></div>}</Field>
                                </div>
                            </Card>

                            <Card title="Product images" description="Add up to five clear images. Kobiza compresses them automatically.">
                                <label className="flex cursor-pointer flex-col items-center justify-center rounded-2xl border-2 border-dashed border-slate-200 bg-slate-50 px-5 py-8 text-center transition hover:border-[#FE851D] hover:bg-[#FFF8F3]"><span className="flex h-11 w-11 items-center justify-center rounded-xl bg-white text-xl text-[#FE6207] shadow-sm">＋</span><span className="mt-3 text-sm font-semibold text-slate-700">Choose images</span><span className="mt-1 text-xs text-slate-400">JPG, PNG or WebP · 5 MB each</span><input type="file" accept="image/jpeg,image/png,image/webp" multiple className="sr-only" onChange={(e) => form.setData('images', Array.from(e.target.files ?? []).slice(0, Math.max(0, 5 - (product?.images.length ?? 0))))} /></label>
                                {(product?.images.length || selectedImages.length) ? <div className="mt-4 grid grid-cols-3 gap-3 sm:grid-cols-5">{product?.images.map((image) => <div key={image.id} className="group relative aspect-square"><img src={image.url} alt={image.alt_text ?? ''} className="h-full w-full rounded-xl border border-slate-200 object-cover" /><button type="button" onClick={() => confirm('Remove this product image?') && router.delete(route('products.images.destroy', [product.id, image.id]), { preserveScroll: true })} className="absolute right-1.5 top-1.5 rounded-lg bg-white/95 px-2 py-1 text-xs font-bold text-rose-600 shadow">×</button></div>)}{selectedImages.map(({ file, url }) => <div key={`${file.name}-${file.lastModified}`} className="relative aspect-square"><img src={url} alt="New upload preview" className="h-full w-full rounded-xl border border-[#FE851D] object-cover" /><span className="absolute bottom-1.5 left-1.5 rounded-md bg-[#040B26]/80 px-1.5 py-0.5 text-[9px] font-semibold text-white">NEW</span></div>)}</div> : null}
                            </Card>

                            {form.data.type === 'physical' && <Card title="Stock" description={editing ? `Current stock: ${currentStock.toLocaleString()}. Use Stock adjustment after saving to keep a complete history.` : 'Enter opening stock for your first location.'}>
                                <div className="grid gap-5 sm:grid-cols-2">
                                    {!editing && !form.data.has_variations && <Field label="Stock quantity" error={form.errors.initial_stock}><input type="number" inputMode="decimal" min="0" step="0.001" value={form.data.initial_stock} onChange={(e) => form.setData('initial_stock', e.target.value)} className="input" /></Field>}
                                    {editing && <div className="rounded-2xl bg-slate-50 p-4"><p className="text-xs text-slate-500">Current stock</p><p className="mt-1 text-xl font-semibold text-[#040B26]">{currentStock.toLocaleString()}</p><Link href={route('inventory.adjust', { product: product!.id })} className="mt-2 inline-flex text-xs font-semibold text-[#D94E00]">Adjust stock →</Link></div>}
                                    {moreOpen && <><Toggle label="Track stock for this product" description="Get low-stock alerts and movement history." checked={form.data.track_inventory} onChange={(value) => form.setData('track_inventory', value)} />{form.data.track_inventory && <Toggle label="Sell when out of stock" description="Allow checkout even when availability is zero." checked={form.data.allow_out_of_stock} onChange={(value) => form.setData('allow_out_of_stock', value)} />}{form.data.track_inventory && <Field label="Stock location" error={form.errors.location_id}><select value={form.data.location_id} onChange={(e) => form.setData('location_id', e.target.value)} className="input">{locations.map((location) => <option key={location.id} value={location.id}>{location.name}</option>)}</select></Field>}</>}
                                </div>
                            </Card>}

                            {moreOpen && <Card title="Variations" description="Use variations when options such as size, colour, weight, flavour, or capacity affect the item.">
                                <Toggle label="This product has variations" description="Each variation can have its own price, SKU, barcode, and stock." checked={form.data.has_variations} onChange={toggleVariations} />
                                {form.data.has_variations && <div className="mt-5 space-y-4">{form.data.variants.map((variant, index) => <VariantCard key={variant.id ?? index} index={index} variant={variant} basePrice={form.data.selling_price} editing={editing} onChange={(changes) => updateVariant(index, changes)} onRemove={() => removeVariant(index)} />)}<button type="button" onClick={() => form.setData('variants', [...form.data.variants, emptyVariant()])} className="w-full rounded-xl border border-dashed border-[#FE851D] bg-[#FFF8F3] px-4 py-3 text-sm font-semibold text-[#C84600]">＋ Add another variation</button></div>}
                            </Card>}

                            <Card title="More options" description="Descriptions, costs, codes, tax, weight, and stock controls.">
                                <button type="button" onClick={() => setMoreOpen(!moreOpen)} className="flex w-full items-center justify-between rounded-xl bg-slate-50 px-4 py-3 text-left text-sm font-semibold text-slate-700"><span>{moreOpen ? 'Hide advanced fields' : 'Show advanced fields'}</span><span>{moreOpen ? '−' : '+'}</span></button>
                                {moreOpen && <div className="mt-5 grid gap-5 sm:grid-cols-2">
                                    <Field label="Product type" error={form.errors.type}><select value={form.data.type} onChange={(e) => { const type = e.target.value; form.setData({ ...form.data, type, track_inventory: type === 'physical' }); }} className="input"><option value="physical">Physical product</option><option value="service">Service</option></select></Field>
                                    <Field label="Inventory use" error={form.errors.inventory_type}><select value={form.data.inventory_type} onChange={(e) => form.setData('inventory_type', e.target.value)} className="input"><option value="resale_product">Resale product</option><option value="ingredient">Ingredient</option><option value="raw_material">Raw material</option><option value="packaging">Packaging</option><option value="consumable">Consumable</option><option value="equipment">Equipment</option><option value="non_stock_expense">Non-stock expense</option></select></Field>
                                    <Field label="Storage area" error={form.errors.storage_area}><input value={form.data.storage_area} onChange={(e) => form.setData('storage_area', e.target.value)} className="input" placeholder="e.g. Main kitchen, cold room" /></Field>
                                    <Field label="Status" error={form.errors.status}><select value={form.data.status} onChange={(e) => form.setData('status', e.target.value)} className="input"><option value="active">Active</option><option value="draft">Draft</option></select></Field>
                                    <Field label="Short description" error={form.errors.short_description} wide><input value={form.data.short_description} onChange={(e) => form.setData('short_description', e.target.value)} className="input" placeholder="A one-line summary for product cards" /></Field>
                                    <Field label="Full description" error={form.errors.description} wide><textarea rows={5} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} className="input" placeholder="Features, benefits, care instructions, or service details" /></Field>
                                    <Field label={`Cost price (${currency})`} error={form.errors.cost_price}><input type="number" min="0" step="0.01" value={form.data.cost_price} onChange={(e) => form.setData('cost_price', e.target.value)} className="input" /></Field>
                                    <Field label={`Compare-at price (${currency})`} error={form.errors.compare_at_price}><input type="number" min="0" step="0.01" value={form.data.compare_at_price} onChange={(e) => form.setData('compare_at_price', e.target.value)} className="input" /></Field>
                                    <Field label="SKU" error={form.errors.sku}><input value={form.data.sku} onChange={(e) => form.setData('sku', e.target.value.toUpperCase())} className="input" placeholder="e.g. SHIRT-001" /></Field>
                                    <Field label="Manual or manufacturer barcode" error={form.errors.barcode}><input value={form.data.barcode} onChange={(e) => form.setData('barcode', e.target.value)} className="input" /><button type="button" onClick={() => setScannerOpen(!scannerOpen)} className="mt-2 text-xs font-semibold text-[#D94E00]">{scannerOpen ? 'Close camera' : 'Scan with camera'}</button>{scannerOpen && <BarcodeCameraScanner onDetected={(value, format) => { form.setData({ ...form.data, barcode: value, barcode_type: barcodeType(format) }); setScannerOpen(false); }} onClose={() => setScannerOpen(false)} />}</Field>
                                    <Field label="Barcode type" error={form.errors.barcode_type}><select value={form.data.barcode_type} onChange={(e) => form.setData('barcode_type', e.target.value)} className="input"><option value="code128">Code 128 (recommended)</option><option value="ean13">EAN-13 manufacturer code</option><option value="ean8">EAN-8 manufacturer code</option><option value="upca">UPC-A manufacturer code</option><option value="upce">UPC-E manufacturer code</option><option value="qrcode">Existing QR code</option><option value="data_matrix">Existing Data Matrix</option></select><p className="mt-1 text-xs text-slate-400">Kobiza never presents generated EAN or UPC values as registered retail GTINs.</p></Field>
                                    <Field label="Unit" error={form.errors.unit}><select value={form.data.unit} onChange={(e) => form.setData('unit', e.target.value)} className="input">{unitOptions.map((unit) => <option key={unit} value={unit}>{unit.replace(/_/g, ' ')}</option>)}</select></Field>
                                    {stations.length > 0 && <Field label="Preparation station" error={form.errors.preparation_station_id}><select value={form.data.preparation_station_id} onChange={(e) => form.setData('preparation_station_id', e.target.value)} className="input"><option value="">Use category default</option>{stations.map((station) => <option key={station.id} value={station.id}>{station.name}</option>)}</select><p className="mt-1 text-xs text-slate-400">Routes this item to Kitchen, Bar, Grill, Dessert, Shisha, or another station.</p></Field>}
                                    <Field label="Weight (kg)" error={form.errors.weight}><input type="number" min="0" step="0.001" value={form.data.weight} onChange={(e) => form.setData('weight', e.target.value)} className="input" /></Field>
                                    <Field label="Tax rate (%)" error={form.errors.tax_rate}><input type="number" min="0" max="100" step="0.01" value={form.data.tax_rate} onChange={(e) => form.setData('tax_rate', e.target.value)} className="input" /></Field>
                                    <Field label="Low-stock alert at" error={form.errors.low_stock_threshold}><input type="number" min="0" step="0.001" value={form.data.low_stock_threshold} onChange={(e) => form.setData('low_stock_threshold', e.target.value)} className="input" /></Field>
                                </div>}
                            </Card>
                        </div>

                        <aside className="space-y-5 lg:sticky lg:top-24 lg:self-start">
                            <Card title="Store visibility" description="Control whether customers can see this item."><Toggle label="Publish to online store" description={form.data.store_visible ? 'Customers can see this product.' : 'Only your team can see this product.'} checked={form.data.store_visible} onChange={(value) => form.setData('store_visible', value)} /></Card>
                            <div className="rounded-3xl bg-[#040B26] p-5 text-white"><p className="text-xs font-semibold uppercase tracking-[.14em] text-[#FE851D]">Before you save</p><ul className="mt-4 space-y-3 text-sm text-slate-300"><Check label="Name and selling price" done={Boolean(form.data.name && form.data.selling_price !== '')} /><Check label="At least one clear image" done={Boolean((product?.images.length ?? 0) + form.data.images.length)} /><Check label="Stock location selected" done={Boolean(form.data.location_id) || !form.data.track_inventory} /><Check label="Variation details" done={!form.data.has_variations || form.data.variants.every((variant) => variant.name || variant.option_values.some((option) => option.value))} /></ul></div>
                        </aside>
                    </div>

                    <div className="sticky bottom-16 z-20 mt-6 flex items-center justify-between gap-2 rounded-2xl border border-slate-200 bg-white/95 p-3 shadow-lg backdrop-blur lg:bottom-4">{!editing ? <FormStatus online={online} saved={saved} /> : <span />}<div className="flex gap-2"><Link href={route('products.index')} className="rounded-xl px-3 py-3 text-sm font-semibold text-slate-600">Cancel</Link><button disabled={form.processing || !online} className="rounded-xl bg-[#FE6207] px-4 py-3 text-sm font-semibold text-white disabled:opacity-50">{form.processing ? 'Saving…' : editing ? 'Save changes' : 'Save product'}</button></div></div>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}

function VariantCard({ variant, index, basePrice, editing, onChange, onRemove }: { variant: VariantForm; index: number; basePrice: string; editing: boolean; onChange: (changes: Partial<VariantForm>) => void; onRemove: () => void }) {
    const updateOption = (optionIndex: number, changes: Partial<OptionValue>) => onChange({ option_values: variant.option_values.map((option, index) => index === optionIndex ? { ...option, ...changes } : option) });
    return <div className="rounded-2xl border border-slate-200 p-4"><div className="flex items-center justify-between"><p className="text-sm font-semibold text-[#040B26]">Variation {index + 1}</p><button type="button" onClick={onRemove} className="rounded-lg px-2 py-1 text-xs font-semibold text-rose-600">Remove</button></div><div className="mt-4 space-y-3">{variant.option_values.map((option, optionIndex) => <div key={optionIndex} className="grid grid-cols-[minmax(110px,.7fr)_1fr_auto] gap-2"><select aria-label={`Option ${optionIndex + 1} type`} value={option.option} onChange={(e) => updateOption(optionIndex, { option: e.target.value })} className="input"><option>Size</option><option>Colour</option><option>Weight</option><option>Flavour</option><option>Capacity</option><option>Material</option><option>Custom</option></select><input aria-label={`Option ${optionIndex + 1} value`} value={option.value} onChange={(e) => updateOption(optionIndex, { value: e.target.value })} className="input" placeholder="e.g. Large" /><button type="button" aria-label="Remove option" onClick={() => onChange({ option_values: variant.option_values.filter((_, index) => index !== optionIndex) })} className="rounded-xl border border-slate-200 px-3 text-slate-400">×</button></div>)}{variant.option_values.length < 4 && <button type="button" onClick={() => onChange({ option_values: [...variant.option_values, { option: 'Colour', value: '' }] })} className="text-xs font-semibold text-[#D94E00]">＋ Add option</button>}</div><div className="mt-4 grid gap-3 sm:grid-cols-3"><SmallField label="Display name"><input value={variant.name} onChange={(e) => onChange({ name: e.target.value })} className="input" placeholder="Auto from options" /></SmallField><SmallField label="Selling price"><input type="number" min="0" step="0.01" value={variant.selling_price} onChange={(e) => onChange({ selling_price: e.target.value })} className="input" placeholder={basePrice || '0.00'} /></SmallField><SmallField label={editing && variant.id ? 'Adjust stock after saving' : 'Opening stock'}><input type="number" min="0" step="0.001" disabled={editing && Boolean(variant.id)} value={variant.stock} onChange={(e) => onChange({ stock: e.target.value })} className="input disabled:bg-slate-100" /></SmallField><SmallField label="SKU"><input value={variant.sku} onChange={(e) => onChange({ sku: e.target.value.toUpperCase() })} className="input" placeholder="Generated if blank" /></SmallField><SmallField label="Cost price"><input type="number" min="0" step="0.01" value={variant.cost_price} onChange={(e) => onChange({ cost_price: e.target.value })} className="input" /></SmallField><SmallField label="Barcode"><input value={variant.barcode} onChange={(e) => onChange({ barcode: e.target.value })} className="input" /></SmallField><SmallField label="Barcode type"><select value={variant.barcode_type} onChange={(e) => onChange({ barcode_type: e.target.value })} className="input"><option value="code128">Code 128</option><option value="ean13">EAN-13</option><option value="ean8">EAN-8</option><option value="upca">UPC-A</option><option value="upce">UPC-E</option><option value="qrcode">QR code</option><option value="data_matrix">Data Matrix</option></select></SmallField></div></div>;
}

function Card({ title, description, children }: { title: string; description: string; children: ReactNode }) { return <section className="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5"><h2 className="text-base font-semibold text-[#040B26]">{title}</h2><p className="mt-1 text-sm leading-5 text-slate-500">{description}</p><div className="mt-4">{children}</div></section>; }
function Field({ label, error, wide = false, children }: { label: string; error?: string; wide?: boolean; children: ReactNode }) { return <label className={wide ? 'sm:col-span-2' : ''}><span className="text-sm font-medium text-slate-700">{label}</span><div className="mt-2">{children}</div><InputError message={error} className="mt-1.5" /></label>; }
function SmallField({ label, children }: { label: string; children: ReactNode }) { return <label><span className="text-xs font-medium text-slate-500">{label}</span><div className="mt-1.5">{children}</div></label>; }
function Toggle({ label, description, checked, onChange }: { label: string; description: string; checked: boolean; onChange: (checked: boolean) => void }) { return <label className="flex cursor-pointer items-start justify-between gap-4 rounded-2xl border border-slate-200 p-4"><span><span className="block text-sm font-semibold text-slate-700">{label}</span><span className="mt-1 block text-xs leading-5 text-slate-500">{description}</span></span><input type="checkbox" checked={checked} onChange={(e) => onChange(e.target.checked)} className="mt-0.5 h-5 w-5 rounded border-slate-300 text-[#FE6207] focus:ring-[#FE6207]" /></label>; }
function Check({ label, done }: { label: string; done: boolean }) { return <li className="flex gap-2"><span className={`flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[10px] ${done ? 'bg-[#FE6207] text-white' : 'border border-white/20 text-transparent'}`}>✓</span><span>{label}</span></li>; }
function barcodeType(format?: string): string { return ({ code_128: 'code128', ean_13: 'ean13', ean_8: 'ean8', upc_a: 'upca', upc_e: 'upce', qr_code: 'qrcode', data_matrix: 'data_matrix' } as Record<string, string>)[(format ?? '').toLowerCase()] ?? 'code128'; }
