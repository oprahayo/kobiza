<!doctype html>
<html><body style="margin:0;background:#FFF8F3;font-family:Arial,sans-serif;color:#040B26">
<div style="max-width:600px;margin:0 auto;padding:32px 20px">
    <div style="background:#fff;border:1px solid #f0e4dc;border-radius:20px;padding:28px">
        <p style="margin:0;color:#FE6207;font-weight:700">KOBIZA INVOICE</p>
        <h1 style="margin:12px 0 8px;font-size:26px">{{ $invoice->invoice_number }}</h1>
        <p style="margin:0;color:#64748b">From {{ $invoice->business->name }}</p>
        <p style="margin:28px 0 8px">Hello {{ $invoice->customer?->name ?? 'Customer' }},</p>
        <p style="line-height:1.6;color:#475569">Your invoice for <strong>{{ $invoice->currency }} {{ number_format((float) $invoice->grand_total, 2) }}</strong> is ready.</p>
        <a href="{{ route('public.invoices.show', $invoice->public_token) }}" style="display:inline-block;margin-top:18px;padding:14px 22px;border-radius:12px;background:#FE6207;color:#fff;text-decoration:none;font-weight:700">View and pay invoice</a>
        <p style="margin-top:28px;font-size:13px;color:#94a3b8">This secure link contains the invoice and payment instructions.</p>
    </div>
</div>
</body></html>
