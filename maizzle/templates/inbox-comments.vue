<template>
  <EmailLayout>
    <EmailMessage authenticated>
      <EmailHeading>
        <Raw>{{ trans_choice('mail.inbox_comments.heading', $peopleCount, ['count' => $peopleCount]) }}</Raw>
      </EmailHeading>

      <p class="m-0 leading-6">
        <Raw>{{ __('mail.inbox_comments.subtitle') }}</Raw>
      </p>

      <PostPreview />

      <Raw>@if(filled($publishedAt))</Raw>
        <p class="m-0 mt-3 text-sm text-muted-foreground"><Raw>{{ __('mail.inbox_comments.published_at', ['time' => $publishedAt, 'timezone' => $timezone]) }}</Raw></p>
      <Raw>@endif</Raw>

      <EmailSpacer height="24px" />

      <EmailButton href="{{ $url }}">
        <Raw>{{ __('mail.inbox_comments.button') }}</Raw>
      </EmailButton>
    </EmailMessage>
  </EmailLayout>
</template>
