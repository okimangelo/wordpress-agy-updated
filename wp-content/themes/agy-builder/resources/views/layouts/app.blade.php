{{-- Roots Sage-inspired Base Layout for AGY Builder --}}
<div class="agy-sage-app" data-env="{{ $environment }}">
  @if (!empty($title))
    @include('partials.page-header')
  @endif

  <main id="primary" class="agy-site-main agy-sage-container">
    {!! $content ?? '' !!}
  </main>
</div>
