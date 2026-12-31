<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Payment;
use App\Services\ActivityLogger;
use App\Services\PaymentService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(array_column(PaymentStatus::cases(), 'value'))],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        return view('admin.payments.index', [
            'filters' => $filters,
            'statuses' => PaymentStatus::cases(),
            'payments' => Payment::query()
                ->with(['booking.car', 'verifier'])
                ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
                ->when($filters['search'] ?? null, function ($query, string $search): void {
                    $query->whereHas('booking', function ($bookingQuery) use ($search): void {
                        $bookingQuery
                            ->where('reference', 'like', '%'.$search.'%')
                            ->orWhere('customer_name', 'like', '%'.$search.'%');
                        foreach (Customer::whatsappSearchVariants($search) as $variant) {
                            $bookingQuery->orWhere('customer_whatsapp', 'like', '%'.$variant.'%');
                        }
                    });
                })
                ->latest('id')
                ->paginate(20)
                ->withQueryString(),
        ]);
    }

    public function proof(Payment $payment, PaymentService $payments, ActivityLogger $activity): StreamedResponse|Response
    {
        $response = $payments->proofResponse($payment);

        if ($response->getStatusCode() === 200) {
            $activity->record(
                'payment.proof_viewed',
                'Bukti pembayaran #'.$payment->id.' dibuka.',
                $payment,
                ['payment_id' => $payment->id, 'booking_id' => $payment->booking_id],
            );
        }

        return $response;
    }

    public function verify(Request $request, Payment $payment, PaymentService $payments): RedirectResponse
    {
        $payments->verify($payment, $request->user());

        return redirect()
            ->route('admin.payments.index')
            ->with('status', 'Pembayaran berhasil diverifikasi dan booking dikonfirmasi.');
    }

    public function reject(Request $request, Payment $payment, PaymentService $payments): RedirectResponse
    {
        $data = $request->validate([
            'admin_note' => ['required', 'string', 'max:1000'],
        ]);

        $payments->reject($payment, $request->user(), $data['admin_note']);

        return redirect()
            ->route('admin.payments.index')
            ->with('status', 'Pembayaran ditolak. Alasan dapat dilihat pelanggan.');
    }
}
