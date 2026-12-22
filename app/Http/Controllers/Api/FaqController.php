<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\PaymentControlController;
use App\Models\Faq;
use Illuminate\Http\Request;

class FaqController extends Controller
{
    /**
     * Get list of active FAQs, with optional category filtering.
     * Automatically hides external payment gateway mentions when online payments are disabled for the platform.
     */
    public function index(Request $request)
    {
        $onlinePaymentsEnabled = PaymentControlController::isEnabledForRequest($request);

        $query = Faq::where('status', 1)->orderBy('order_sequence', 'asc')->latest('id');

        if ($request->has('category') && !empty($request->category) && strtolower($request->category) !== 'all') {
            $query->where('category', $request->category);
        }

        $rawFaqs = $query->get();

        if (!$onlinePaymentsEnabled) {
            $rawFaqs = $rawFaqs->reject(function ($faq) {
                $cat = strtolower(trim((string) $faq->category));
                $q = strtolower((string) $faq->question);
                return $cat === 'payment'
                    || str_contains($q, 'payment method')
                    || str_contains($q, 'طرق الدفع')
                    || str_contains($q, 'وسائل الدفع')
                    || str_contains($q, 'knet')
                    || str_contains($q, 'apple pay');
            })->values();
        }

        $faqs = $rawFaqs->map(function ($faq) use ($onlinePaymentsEnabled) {
            $question = (string) $faq->question;
            $answer = (string) $faq->answer;
            if (!$onlinePaymentsEnabled) {
                $question = PaymentControlController::sanitizeGatewayMentions($question);
                $answer = PaymentControlController::sanitizeGatewayMentions($answer);
            }
            return [
                'id' => (string) $faq->id,
                'question' => $question,
                'answer' => $answer,
                'category' => (string) $faq->category,
                'order_sequence' => (int) $faq->order_sequence,
            ];
        });

        $categories = $faqs->pluck('category')->filter()->unique()->values();

        return response()->json([
            'status' => true,
            'message' => 'FAQs retrieved successfully',
            'categories' => $categories,
            'data' => $faqs,
        ], 200);
    }
}
