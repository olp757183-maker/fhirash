<div class="bc-sticker">
  <div class="bc-sticker-title">{{ $title->title }}</div>
  <div class="bc-sticker-meta">
    <span>كود: <strong class="mono" dir="ltr">{{ $title->code ?? '—' }}</strong></span>
    <span>ديوي: <strong class="mono" dir="ltr">{{ $title->dewey_code ?? $title->category?->dewey ?? '—' }}</strong></span>
  </div>
  <div class="bc-sticker-svg">{!! \App\Support\Code128::svg($copy->barcode, 42, 2) !!}</div>
  <div class="bc-sticker-code mono" dir="ltr">{{ $copy->barcode }}</div>
</div>
