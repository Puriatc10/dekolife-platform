<x-layouts.panel :title="trim($__env->yieldContent('title', 'پنل'))" :panel="$panel ?? null">
    @yield('content')
</x-layouts.panel>
