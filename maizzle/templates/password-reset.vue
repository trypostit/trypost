<template>
  <EmailLayout>
    <EmailMessage>
      <EmailHeading><Raw>{{ __('mail.password_reset.subject') }}</Raw></EmailHeading>

      <p class="leading-6 mt-0">
        <Raw>{{ __('mail.password_reset.greeting', ['name' => $user->name]) }}</Raw>
      </p>

      <p class="leading-6">
        <Raw>{{ __('mail.password_reset.body') }}</Raw>
      </p>

      <EmailSpacer height="24px" />

      <EmailButton href="{{ $url }}">
        <Raw>{{ __('mail.password_reset.button') }}</Raw>
      </EmailButton>

      <EmailSpacer height="24px" />

      <p class="leading-6">
        <Raw>{{ __('mail.password_reset.expiry') }}</Raw>
      </p>
      <p class="leading-6 mb-0">
        <Raw>{{ __('mail.layout.signoff') }}</Raw>
        <br />
        <Raw>{{ __('mail.layout.team') }}</Raw>
      </p>
    </EmailMessage>
  </EmailLayout>
</template>
