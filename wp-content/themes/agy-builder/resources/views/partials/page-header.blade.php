{{-- Sage Page Header Partial --}}
<header class="agy-sage-page-header">
  <div class="agy-sage-container">
    <h1 class="agy-sage-title">{{ $title }}</h1>
    @if (!empty($subtitle))
      <p class="agy-sage-subtitle">{{ $subtitle }}</p>
    @endif
  </div>
</header>
