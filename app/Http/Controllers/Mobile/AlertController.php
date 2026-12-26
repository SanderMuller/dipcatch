<?php declare(strict_types=1);

namespace App\Http\Controllers\Mobile;

use App\Actions\Products\AlertTargetRefusal;
use App\Actions\Products\SaveAlert;
use App\Actions\Products\SetAlertTarget;
use App\Enums\ExtensionErrorCode;
use App\Http\Controllers\Concerns\FindsOwnProduct;
use App\Http\Controllers\Controller;
use App\Http\Extension\ExtensionError;
use App\Http\Mobile\MobilePresenter;
use App\Http\Requests\Mobile\SetAlertRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The price a product alerts at. Without one, a large drop alerts. */
final class AlertController extends Controller
{
    use FindsOwnProduct;

    public function update(SetAlertRequest $request, string $product, SetAlertTarget $setTarget): JsonResponse
    {
        $owned = $this->ownedProduct($request, $product);
        $input = $request->safe();
        // As it was sent: a number read as text is rounded to 14 digits.
        $value = $request->validated('value');

        $result = $request->isPerUnit()
            ? $setTarget->perUnit($owned, is_numeric($value) ? $value : '0', $input->string('unit')->toString())
            : $setTarget->packPrice($owned, $input->string('value')->toString(), $input->string('shop_id')->toString());

        if ($result instanceof AlertTargetRefusal) {
            throw ExtensionError::of(ExtensionErrorCode::InvalidInput, self::reason($result));
        }

        return response()->json(['product' => MobilePresenter::productDetail($result)]);
    }

    public function destroy(Request $request, string $product, SaveAlert $save): JsonResponse
    {
        $owned = $this->ownedProduct($request, $product);

        $save($owned, [
            'unit_price_target' => null,
            'unit_price_target_unit' => null,
            'unit_price_target_shop_id' => null,
        ], suggestedTarget: null);

        return response()->json(['product' => MobilePresenter::productDetail($owned->refresh())]);
    }

    private static function reason(AlertTargetRefusal $refusal): string
    {
        return match ($refusal) {
            AlertTargetRefusal::NoUnit, AlertTargetRefusal::UnitChanged => __('This product is compared in another unit now. Check the price and save again.'),
            AlertTargetRefusal::ShopNotBuyable, AlertTargetRefusal::PackPriceNeedsShop, AlertTargetRefusal::PercentageNeedsShop => __('You cannot buy it at that shop right now. Pick another shop.'),
            AlertTargetRefusal::PackPriceTooLow, AlertTargetRefusal::PercentageTooHigh => __('That price is too low. Enter a higher one.'),
        };
    }
}
