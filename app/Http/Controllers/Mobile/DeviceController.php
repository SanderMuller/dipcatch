<?php declare(strict_types=1);

namespace App\Http\Controllers\Mobile;

use App\Actions\Mobile\RegisterDevice;
use App\Enums\ExtensionErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Extension\ExtensionError;
use App\Http\Requests\Mobile\RegisterDeviceRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use PDOException;
use RuntimeException;

/** Push alerts on this phone, on or off. */
final class DeviceController extends Controller
{
    public function update(RegisterDeviceRequest $request, string $installation, RegisterDevice $register): Response
    {
        /** @var User $user */
        $user = $request->user();
        $input = $request->safe();

        try {
            $register(
                $user,
                Str::lower($installation),
                $input->string('push_token')->toString(),
                $input->string('platform')->toString(),
                $input->string('app_version')->toString(),
            );
        } catch (PDOException $exception) {
            // Its message can hold the push token, which must not reach a log. Not
            // only a QueryException: Laravel has its own class for a deadlock.
            report(new RuntimeException("A phone could not be registered: SQLSTATE {$exception->getCode()}."));

            throw ExtensionError::of(ExtensionErrorCode::TryAgainLater);
        }

        return response()->noContent();
    }

    /** Answers the same when the phone was not registered: the app wants it off. */
    public function destroy(Request $request, string $installation): Response
    {
        /** @var User $user */
        $user = $request->user();

        $user->mobileDevices()->whereKey($installation)->delete();

        return response()->noContent();
    }
}
