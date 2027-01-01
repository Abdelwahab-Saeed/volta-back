<?php

namespace App\Http\Controllers\Api;

use App\Support\Money;
use App\Http\Controllers\Controller;
use App\Models\Coupon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

use App\Traits\ApiResponse;

class CouponController extends Controller
{
    use ApiResponse;

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return $this->successResponse(Coupon::all(), 'تم جلب الكوبونات بنجاح');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            // A deleted coupon's code can be used again
            'code' => ['required', Rule::unique('coupons', 'code')->withoutTrashed()],
            'type' => 'required|in:fixed,percent',
            'value' => ['required', 'numeric', 'min:0', Rule::when($request->input('type') === 'percent', ['integer', 'max:100'])],
            'min_order_amount' => 'nullable|numeric|min:0',
            'starts_at' => 'nullable|date',
            'expires_at' => 'nullable|date|after_or_equal:starts_at',
            'max_uses' => 'nullable|integer|min:1',
        ]);

        $coupon = Coupon::create(Coupon::fromInput($validated));

        return $this->successResponse($coupon, 'تم إضافة الكوبون بنجاح', 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(Coupon $coupon)
    {
        return $this->successResponse($coupon, 'تم جلب بيانات الكوبون بنجاح');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Coupon $coupon)
    {
        $validated = $request->validate([
            'code' => ['sometimes', 'string', Rule::unique('coupons')->ignore($coupon->id)->withoutTrashed()],
            'type' => 'sometimes|in:fixed,percent',
            'value' => ['sometimes', 'numeric', 'min:0', Rule::when($request->input('type', $coupon->type) === 'percent', ['integer', 'max:100'])],
            'min_order_amount' => 'nullable|numeric|min:0',
            'starts_at' => 'nullable|date',
            'expires_at' => 'nullable|date|after_or_equal:starts_at',
            'max_uses' => 'nullable|integer|min:1',
        ]);

        $coupon->update(Coupon::fromInput($validated, $coupon->type));

        return $this->successResponse($coupon, 'تم تحديث بيانات الكوبون بنجاح');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Coupon $coupon)
    {
        $coupon->delete();
        return $this->successResponse(null, 'تم حذف الكوبون بنجاح');
    }

    /**
     * Apply a coupon to verify its validity and calculate discount.
     * Does NOT increment usage counts. Open to guests, so the usage counts are not sent.
     */
    public function apply(Request $request)
    {
        $request->validate([
            'code' => 'required|string',
            'cart_total' => 'required|numeric|min:0',
        ]);

        $coupon = Coupon::where('code', $request->code)->first();

        if (!$coupon) {
            return $this->errorResponse('كود الكوبون غير صحيح', 404);
        }

        // 1. Check max uses limit
        if ($coupon->max_uses && $coupon->times_used >= $coupon->max_uses) {
            return $this->errorResponse('عذراً، وصل الكوبون للحد الأقصى من الاستخدام', 422);
        }

        // 2. General validity (expiry, min amount)
        $cartTotal = Money::fromPounds($request->cart_total);

        if (!$coupon->isValid($cartTotal)) {
             return $this->errorResponse('الكوبون غير صالح لهذا الطلب (تحقق من الحد الأدنى أو تاريخ انتهاء الصلاحية)', 422);
        }

        return $this->successResponse([
            'coupon' => $coupon->makeHidden(['max_uses', 'times_used']),
            'discount_amount' => Money::toPounds($coupon->calculateDiscount($cartTotal)),
        ], 'تم تطبيق الكوبون بنجاح');
    }
}
