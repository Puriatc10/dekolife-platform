@auth
    <x-layouts.panel :title="trim($__env->yieldContent('title', 'پنل کاربری'))">
        @if (View::hasSection('heading') || View::hasSection('lead'))
            <div class="space-y-1.5">
                @hasSection('heading')
                    <h1 class="m-0 text-xl font-extrabold text-neutral-900 md:text-2xl">@yield('heading')</h1>
                @endif
                @hasSection('lead')
                    <div class="text-sm leading-relaxed text-neutral-600">@yield('lead')</div>
                @endif
            </div>
        @endif

        <x-ui.card>
            @yield('content')
        </x-ui.card>
    </x-layouts.panel>
@else
    <x-layouts.auth
        :title="trim($__env->yieldContent('title', 'حساب کاربری'))"
        :heading="View::hasSection('heading') ? trim($__env->yieldContent('heading')) : null"
    >
        @hasSection('lead')
            <x-slot:lead>@yield('lead')</x-slot:lead>
        @endif
        @yield('content')
    </x-layouts.auth>
@endauth
