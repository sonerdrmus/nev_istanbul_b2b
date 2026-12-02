<?php

namespace App\Mail;

use App\Models\Order;
use App\Support\OrderPendingMailData;
use App\Support\StoreLocale;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class OrderPendingCustomerMail extends Mailable
{
    public function __construct(public Order $order)
    {
        $locale = $this->resolveLocale();
        $this->locale($locale);
    }

    private function resolveLocale(): string
    {
        $this->order->loadMissing('user');
        $user = $this->order->user;
        if ($user instanceof \App\Models\User) {
            $preferred = $user->notificationLocale();
            if (StoreLocale::isSupported($preferred)) {
                return $preferred;
            }
        }

        $orderLocale = (string) ($this->order->locale ?? '');
        if (StoreLocale::isSupported($orderLocale)) {
            return $orderLocale;
        }

        return StoreLocale::default();
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('store.order_mail.customer_subject', [
                'number' => $this->order->order_number,
                'app' => config('app.name', 'Nevistanbul'),
            ], $this->locale),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.order-pending-customer',
            with: [
                'order' => $this->order,
                'items' => OrderPendingMailData::items($this->order),
                'statusLabel' => OrderPendingMailData::statusLabel($this->order),
                'totalFormatted' => OrderPendingMailData::orderTotalLabel($this->order),
                'shippingFormatted' => OrderPendingMailData::money((float) $this->order->shipping_cost),
            ],
        );
    }
}
