<script setup lang="ts">
useDoctype('');

const previewFiller = '&#8199;&#65279;&#847; '.repeat(150);
</script>

<template>
  <Raw>
    @use('App\Enums\User\Locale')
    @php
      $direction = Locale::tryFrom(app()->getLocale())?->direction() ?? 'ltr';
    @endphp

    <!DOCTYPE html>
    <html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $direction }}" xmlns:v="urn:schemas-microsoft-com:vml">
  </Raw>
  <head>
    <meta charset="utf-8">
    <meta name="x-apple-disable-message-reformatting">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="format-detection" content="telephone=no, date=no, address=no, email=no, url=no">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <Raw>
      <!--[if mso]>
      <noscript>
        <xml>
          <o:OfficeDocumentSettings xmlns:o="urn:schemas-microsoft-com:office:office">
            <o:PixelsPerInch>96</o:PixelsPerInch>
          </o:OfficeDocumentSettings>
        </xml>
      </noscript>
      <style>
        td,th,div,p,a,h1,h2,h3,h4,h5,h6 {font-family: "Segoe UI", sans-serif; mso-line-height-rule: exactly;}
      </style>
      <![endif]-->
      @if(isset($title))
      <title>{{ $title }}</title>
      @endif
    </Raw>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600&family=Outfit:wght@600&display=swap" rel="stylesheet" media="screen">
    <style>
      @import "@maizzle/tailwindcss";

      @theme {
        --color-canvas: #f7f6f3;
        --color-surface: #ffffff;
        --color-foreground: #292928;
        --color-muted: #f7f6f3;
        --color-muted-foreground: #5a5a59;
        --color-border: #eae8e5;
        --color-primary: #ddd6fe;
        --color-primary-text: #6d28d9;
        --color-success-subtle: #d9f1d1;
        --color-success-text: #337046;
        --color-critical-subtle: #ffdbd6;
        --color-destructive-text: #7f0f00;

        --font-sans: Inter, Arial, Helvetica, sans-serif;
        --font-heading: Outfit, Inter, Arial, Helvetica, sans-serif;

        --text-xs--line-height: initial;
        --text-sm--line-height: initial;
        --text-base--line-height: initial;
        --text-2xl--line-height: initial;
      }

      .email-context {
        @apply mt-4 rounded-lg bg-muted p-4;
      }

      img {
        @apply max-w-full align-middle;
      }
    </style>
  </head>
  <body class="m-0 p-0 w-full bg-canvas [word-break:break-word] [-webkit-font-smoothing:antialiased]">
    <Raw>@if(isset($previewText))</Raw>
    <div class="hidden">
      <Raw>{{ $previewText }}</Raw>
      <Raw :content="previewFiller"></Raw>
    </div>
    <Raw>@endif</Raw>
    <div role="article" aria-roledescription="email" aria-label="{{ $title }}" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
      <slot />
    </div>
  </body>
  <Raw></html></Raw>
</template>
