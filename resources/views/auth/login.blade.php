<x-guest-layout>

<div class="min-h-screen flex bg-white">

    {{-- LEFT IMAGE --}}
    <div class="relative hidden flex-1 overflow-hidden lg:block">

        <img
            src="{{ asset('images/login-bg.webp') }}"
            class="absolute inset-0 w-full h-full object-cover"
            alt="">

        {{-- Overlay --}}
        <div class="absolute inset-0 bg-gradient-to-r from-black/40 via-black/15 to-transparent"></div>

        {{-- Optional Text --}}

    </div>


    {{-- RIGHT LOGIN --}}
   <main class="flex w-full items-center justify-center bg-white px-6 py-10 sm:px-10 lg:w-[42%] lg:shrink-0 xl:w-[36%]">

    <div class="w-full max-w-md">

        {{-- Logo --}}
        <div class="mb-8 sm:mb-10">
            <h1 class="sr-only">{{ config('app.name') }}</h1>
            <x-application-logo alt="" class="h-auto w-full max-w-80" />
            <p class="mt-3 max-w-sm text-sm font-medium leading-relaxed text-gray-600 sm:text-base">{{ config('app.full_name') }}</p>
        </div>

        <x-auth-session-status
            class="mb-6"
            :status="session('status')" />

        <form method="POST"
              action="{{ route('login') }}"
              class="space-y-7">

            @csrf

            {{-- Username --}}
            <div>

                <label for="username"
                    class="block text-sm font-semibold text-gray-700 mb-2">

                    Username

                </label>

                <input
                    id="username"
                    type="text"
                    name="username"
                    value="{{ old('username') }}"
                    required
                    autofocus
                    autocomplete="username"
                    placeholder="Masukkan username"

                    class="w-full
                           border-0
                           border-b-2
                           border-gray-300
                           bg-transparent
                           px-0
                           py-3
                           text-lg
                           focus:border-blue-600
                           focus:ring-0
                           placeholder:text-gray-400">

                <x-input-error
                    :messages="$errors->get('username')"
                    class="mt-2"/>

            </div>

            {{-- Password --}}
            <div>

                <label for="password"
                    class="block text-sm font-semibold text-gray-700 mb-2">

                    Password

                </label>

                <div class="relative">

                    <input
                        id="password"
                        type="password"
                        name="password"
                        required
                        autocomplete="current-password"
                        placeholder="Masukkan password"

                        class="w-full
                               border-0
                               border-b-2
                               border-gray-300
                               bg-transparent
                               px-0
                               py-3
                               pr-12
                               text-lg
                               focus:border-blue-600
                               focus:ring-0
                               placeholder:text-gray-400">

                    <button
                        type="button"
                        onclick="togglePassword()"
                        class="absolute right-0 top-1/2 -translate-y-1/2 text-sm font-medium text-blue-600 hover:text-blue-800">

                        Show

                    </button>

                </div>

                <x-input-error
                    :messages="$errors->get('password')"
                    class="mt-2"/>

            </div>

            {{-- Remember --}}
            <div class="flex items-center justify-between">

                <label class="flex items-center">

                    <input
                        type="checkbox"
                        name="remember"
                        value="1"
                        @checked(old('remember', true))
                        class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">

                    <span class="ml-2 text-sm text-gray-600">
                        Ingat saya
                    </span>

                </label>

            </div>

            {{-- Button --}}
            <button
                type="submit"
                class="w-full
                       h-12
                       rounded-xl
                       bg-blue-700
                       text-white
                       font-semibold
                       text-lg
                       hover:bg-blue-800
                       transition
                       duration-300">

                Login

            </button>

        </form>

        {{-- PWA: tawarkan pemasangan di HP (tersembunyi di desktop tanpa dukungan install) --}}
        <x-pwa-install class="mt-6" />

        <div class="mt-12 text-sm text-gray-400">
            © {{ date('Y') }} {{ config('app.name') }}
            @if ($version)
                <span class="ml-1 whitespace-nowrap text-gray-500">&middot; {{ $version }}</span>
            @endif
        </div>

    </div>

</main>
</div>


<script>

function togglePassword(){

    const password=document.getElementById('password');
    const button=event.currentTarget;

    if(password.type==="password"){

        password.type="text";
        button.innerHTML="Hide";

    }else{

        password.type="password";
        button.innerHTML="Show";

    }

}

</script>

</x-guest-layout>
