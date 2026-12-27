@use('App\Http\Mobile\AppSignIn')
@use('App\Http\Mobile\LogoutResponse')
<x-layouts::auth :title="__('Confirm your email address')" robots="noindex">
    <div class="mt-4 flex flex-col gap-6">
        <flux:text class="text-center">
            {{ __('Please verify your email address by clicking on the link we just emailed to you.') }}
        </flux:text>

        @if (session('status') == 'verification-link-sent')
            <flux:text class="text-center font-medium !dark:text-green-400 !text-green-600">
                {{ __('We sent a new link to the email address you signed up with.') }}
            </flux:text>
        @endif

        <div class="flex flex-col items-center justify-between space-y-3">
            <form method="POST" action="{{ route('verification.send') }}">
                @csrf
                <flux:button type="submit" variant="primary" class="w-full">
                    {{ __('Send the email again') }}
                </flux:button>
            </form>

            <form method="POST" action="{{ route('logout') }}">
                @csrf
                {{-- Logging out drops the session, and with it the way back to a sign-in from the app. --}}
                @if (($appSignIn = AppSignIn::pendingUrl()) !== null)
                    <input type="hidden" name="{{ LogoutResponse::FIELD }}" value="{{ $appSignIn }}">
                @endif
                <flux:button variant="ghost" type="submit" class="text-sm cursor-pointer" data-test="logout-button">
                    {{ __('Log out') }}
                </flux:button>
            </form>
        </div>
    </div>
</x-layouts::auth>
