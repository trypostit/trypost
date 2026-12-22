<template>
  <EmailLayout>
    <EmailMessage>
      <EmailHeading><Raw>{{ __('mail.email_verification.subject') }}</Raw></EmailHeading>

      <p class="leading-6 mt-0">
        <Raw>{{ __('mail.email_verification.greeting', ['name' => $user->name]) }}</Raw>
      </p>

      <p class="leading-6">
        <Raw>{{ __('mail.email_verification.body') }}</Raw>
      </p>

      <EmailSpacer height="24px" />

      <EmailButton href="{{ $url }}">
        <Raw>{{ __('mail.email_verification.button') }}</Raw>
      </EmailButton>

      <EmailSpacer height="24px" />

      <p class="leading-6">
        <Raw>{{ __('mail.email_verification.ignore') }}</Raw>
      </p>
      <p class="leading-6 mb-0">
        <Raw>{{ __('mail.layout.signoff') }}</Raw>
        <br />
        <Raw>{{ __('mail.layout.team') }}</Raw>
      </p>
    </EmailMessage>
  </EmailLayout>
</template>
