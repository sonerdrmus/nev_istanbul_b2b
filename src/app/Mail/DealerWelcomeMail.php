<?php

namespace App\Mail;

use App\Models\DealerRequest;
use App\Support\StoreLocale;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class DealerWelcomeMail extends Mailable
{
    public function __construct(
        public DealerRequest $dealerRequest,
        public string $loginUrl = '',
    ) {
        $locale = $this->dealerRequest->notificationLocale();
        $this->locale($locale);

        if ($this->loginUrl === '') {
            $this->loginUrl = route('store.login.show', [
                'locale' => StoreLocale::isSupported($locale) ? $locale : StoreLocale::default(),
            ]);
        }
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('store.dealer_welcome_mail.subject', [
                'app' => config('app.name', 'Nevistanbul'),
            ], $this->locale),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.dealer-welcome',
        );
    }
}
