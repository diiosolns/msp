<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Mail\ContactEnquiryMail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Throwable;

class ContactController extends Controller
{
    public function submit(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'institution' => ['nullable', 'string', 'max:150'],
            'subject' => ['required', Rule::in([
                'Demo Request', 'General Enquiry', 'Technical Support',
                'Pricing and Subscription', 'Partnership', 'Other',
            ])],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
            'website' => ['nullable', 'max:0'],
        ]);

        $key = 'contact-form:' . sha1($request->ip());

        if (RateLimiter::tooManyAttempts($key, 5)) {
            return back()->withInput($request->except('website'))
                ->withErrors(['message' => 'Too many requests. Please try again later.']);
        }

        RateLimiter::hit($key, 3600);

        unset($data['website']);

        try {
            Mail::to(config('mail.contact_address'))
                ->send(new ContactEnquiryMail($data));

            return redirect()->route('marketing.contact')
                ->with('success', 'Thank you for contacting us. Your message has been received successfully.');
        } catch (Throwable $e) {
            report($e);

            return back()->withInput($request->except('website'))
                ->withErrors(['message' => 'We could not send your message. Please try again or contact us by email.']);
        }
    }
}
