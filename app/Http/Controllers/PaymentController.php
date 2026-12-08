<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePaymentProofRequest;
use App\Models\Booking;
use App\Services\PaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

class PaymentController extends Controller
{
    public function store(
        StorePaymentProofRequest $request,
        string $reference,
        PaymentService $payments,
    ): RedirectResponse {
        $booking = Booking::query()->where('reference', $reference)->firstOrFail();
        $proof = $request->file('proof');

        if (! $proof instanceof UploadedFile) {
            throw ValidationException::withMessages([
                'proof' => 'Unggah bukti transfer berupa gambar yang valid.',
            ]);
        }

        $payments->submitProof($booking, $request->validated('tracking_token'), $proof);

        return redirect()
            ->route('bookings.created', $booking->reference)
            ->with('tracking_token', $request->validated('tracking_token'));
    }
}
