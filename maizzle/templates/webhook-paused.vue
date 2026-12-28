<template>
  <EmailLayout>
    <EmailMessage authenticated>
      <EmailHeading>
        <Raw>{{ __('mail.webhook_paused.heading') }}</Raw>
      </EmailHeading>

      <p class="m-0 leading-6">
        <Raw>{{ __('mail.webhook_paused.body') }}</Raw>
      </p>

      <div class="email-context">
        <p class="m-0 text-sm text-muted-foreground">
          <Raw>{{ __('webhooks.create.endpoint') }}</Raw>
        </p>
        <p dir="ltr" class="m-0 mt-2 text-sm font-semibold text-foreground break-all">
          <Raw>{{ $endpoint }}</Raw>
        </p>
      </div>

      <p class="m-0 mt-6 leading-6">
        <Raw>{{ __('mail.webhook_paused.next_steps') }}</Raw>
      </p>

      <EmailSpacer height="24px" />

      <EmailButton href="{{ $url }}">
        <Raw>{{ __('mail.webhook_paused.button') }}</Raw>
      </EmailButton>
    </EmailMessage>
  </EmailLayout>
</template>
