<!doctype html>
<html><body style="margin:0;background:#FFF8F3;font-family:Arial,sans-serif;color:#040B26">
<div style="max-width:600px;margin:0 auto;padding:32px 20px"><div style="background:#fff;border:1px solid #f0e4dc;border-radius:20px;padding:28px">
<p style="margin:0;color:#FE6207;font-weight:700">ORDER RECEIVED</p><h1 style="margin:12px 0 8px;font-size:26px">{{ $order->order_number }}</h1>
<p style="margin:0;color:#64748b">{{ $order->business->name }} has received your order.</p>
<p style="margin:28px 0 8px">Order total: <strong>{{ $order->currency }} {{ number_format((float) $order->grand_total, 2) }}</strong></p>
<p style="line-height:1.6;color:#475569">Payment: {{ str_replace('_', ' ', ucfirst($order->payment_status)) }}. We will update the secure tracking page as your order progresses.</p>
<a href="{{ route('public.orders.track.show', $order->public_token) }}" style="display:inline-block;margin-top:18px;padding:14px 22px;border-radius:12px;background:#FE6207;color:#fff;text-decoration:none;font-weight:700">Track order</a>
<p style="margin-top:28px;font-size:13px;color:#94a3b8">Do not share your secure tracking link publicly.</p>
</div></div></body></html>
