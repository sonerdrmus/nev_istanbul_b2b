<?php

namespace App\Mail;

use App\Models\DealerRequest;
use App\Models\User;
use App\Support\StoreLocale;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class DealerApprovedMail extends Mailable
{
    public function __construct(
        public DealerRequest $dealerRequest,
        public User $user,
        public ?string $generatedPassword = null,
        public string $loginUrl = '',
    ) {
        $locale = $this->user->notificationLocale();
        if (! StoreLocale::isSupported($locale)) {
            $locale = $this->dealerRequest->notificationLocale();
        }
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
            subject: __('store.dealer_mail.subject', [
                'app' => config('app.name', 'Nevistanbul'),
            ], $this->locale),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.dealer-approved',
        );
    }
}
