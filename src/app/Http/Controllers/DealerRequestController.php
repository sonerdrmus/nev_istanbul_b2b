<?php

namespace App\Http\Controllers;

use App\Mail\DealerWelcomeMail;
use App\Models\DealerRequest;
use App\Services\MailConfigApplicator;
use App\Support\CountryCatalog;
use App\Support\MathCaptcha;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Throwable;

class DealerRequestController extends Controller
{
    public function store(Request $request)
    {
        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', Password::min(8)->mixedCase()->numbers()->symbols(), 'confirmed'],
            'captcha_answer' => ['required', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! MathCaptcha::check(is_scalar($value) ? (string) $value : null)) {
                    $fail(__('store.captcha.invalid'));
                }
            }],
            'phone' => ['required', 'string', 'max:64'],
            'mobile_phone' => ['nullable', 'string', 'max:64'],
            'business_name' => ['required', 'string', 'max:255'],
            'address_line_1' => ['required', 'string', 'max:255'],
            'address_line_2' => ['nullable', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:120'],
            'postcode' => ['required', 'string', 'max:32'],
            'country' => ['required', 'string', 'size:2', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! CountryCatalog::isValidCode(is_scalar($value) ? (string) $value : null)) {
                    $fail(__('store.dealer.country_invalid'));
                }
            }],
            'different_delivery_address' => ['sometimes', 'boolean'],
            'delivery_address_line_1' => ['required_if:different_delivery_address,1', 'nullable', 'string', 'max:255'],
            'delivery_address_line_2' => ['nullable', 'string', 'max:255'],
            'delivery_city' => ['required_if:different_delivery_address,1', 'nullable', 'string', 'max:120'],
            'delivery_postcode' => ['required_if:different_delivery_address,1', 'nullable', 'string', 'max:32'],
            'delivery_country' => ['required_if:different_delivery_address,1', 'nullable', 'string', 'size:2', function (string $attribute, mixed $value, \Closure $fail): void {
                if ($value === null || $value === '') {
                    return;
                }
                if (! CountryCatalog::isValidCode(is_scalar($value) ? (string) $value : null)) {
                    $fail(__('store.dealer.country_invalid'));
                }
            }],
            'business_type' => ['nullable', 'string', 'max:255'],
            'limited_company_name' => ['nullable', 'string', 'max:255'],
            'company_registration_number' => ['nullable', 'string', 'max:128'],
            'vat_reg_number' => ['nullable', 'string', 'max:128'],
            'website' => ['nullable', 'string', 'max:2048'],
            'facebook' => ['nullable', 'string', 'max:2048'],
            'instagram' => ['nullable', 'string', 'max:2048'],
            'twitter' => ['nullable', 'string', 'max:2048'],
            'linkedin' => ['nullable', 'string', 'max:2048'],
            'business_profile' => ['nullable', 'string', Rule::in(DealerRequest::BUSINESS_PROFILES)],
            'interest_areas' => ['nullable', 'array'],
            'interest_areas.*' => ['string', Rule::in(DealerRequest::INTEREST_AREA_KEYS)],
            'how_heard_about_us' => ['required', 'string', 'max:500'],
            'terms_accepted' => ['accepted'],
        ], [
            'password.min' => __('store.dealer.password_hint_strong'),
        ]);

        $email = strtolower(trim((string) $validated['email']));
        $emailTaken = DealerRequest::query()->where('email', $email)->exists()
            || \App\Models\User::query()->where('email', $email)->exists();
        if ($emailTaken) {
            throw ValidationException::withMessages([
                'email' => __('store.dealer.email_unavailable'),
            ]);
        }
        $validated['email'] = $email;

        $fullName = trim($validated['first_name'].' '.$validated['last_name']);

        $differentDelivery = $request->boolean('different_delivery_address');
        $country = strtoupper(trim((string) $validated['country']));
        $preferredLocale = CountryCatalog::localeForCountry($country);

        $dealerRequest = DealerRequest::create([
            'full_name' => $fullName,
            'first_name' => $validated['first_name'],
            'last_name' => $validated['last_name'],
            'tc_no' => null,
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'phone' => $validated['phone'],
            'mobile_phone' => $validated['mobile_phone'] ?? null,
            'address' => null,
            'business_name' => $validated['business_name'],
            'address_line_1' => $validated['address_line_1'],
            'address_line_2' => $validated['address_line_2'] ?? null,
            'city' => $validated['city'],
            'postcode' => $validated['postcode'],
            'country' => $country,
            'preferred_locale' => $preferredLocale,
            'different_delivery_address' => $differentDelivery,
            'delivery_address_line_1' => $differentDelivery ? ($validated['delivery_address_line_1'] ?? null) : null,
            'delivery_address_line_2' => $differentDelivery ? ($validated['delivery_address_line_2'] ?? null) : null,
            'delivery_city' => $differentDelivery ? ($validated['delivery_city'] ?? null) : null,
            'delivery_postcode' => $differentDelivery ? ($validated['delivery_postcode'] ?? null) : null,
            'delivery_country' => $differentDelivery ? strtoupper(trim((string) ($validated['delivery_country'] ?? ''))) ?: null : null,
            'business_type' => $validated['business_type'] ?? null,
            'limited_company_name' => $validated['limited_company_name'] ?? null,
            'company_registration_number' => $validated['company_registration_number'] ?? null,
            'vat_reg_number' => $validated['vat_reg_number'] ?? null,
            'website' => $validated['website'] ?? null,
            'facebook' => $validated['facebook'] ?? null,
            'instagram' => $validated['instagram'] ?? null,
            'twitter' => $validated['twitter'] ?? null,
            'linkedin' => $validated['linkedin'] ?? null,
            'business_profile' => $validated['business_profile'] ?? null,
            'interest_areas' => array_values(array_unique($validated['interest_areas'] ?? [])),
            'how_heard_about_us' => $validated['how_heard_about_us'],
            'terms_accepted' => true,
            'status' => 'pending',
        ]);

        $this->sendWelcomeMail($dealerRequest);

        return redirect()->route('home')
            ->with('success', __('store.dealer.request_received'))
            ->with('show_dealer_success_modal', true);
    }

    private function sendWelcomeMail(DealerRequest $dealerRequest): void
    {
        try {
            app(MailConfigApplicator::class)->apply();
            Mail::to($dealerRequest->email)->send(new DealerWelcomeMail($dealerRequest));
        } catch (Throwable $e) {
            Log::warning('Dealer welcome mail failed', [
                'dealer_request_id' => $dealerRequest->id,
                'email' => $dealerRequest->email,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
