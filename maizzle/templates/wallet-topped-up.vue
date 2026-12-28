<template>
  <EmailLayout>
    <EmailMessage authenticated>
      <EmailHeading>
        <Raw>{{ __('mail.wallet_topped_up.heading') }}</Raw>
      </EmailHeading>

      <p class="m-0 leading-6">
        <Raw>{{ __('mail.wallet_topped_up.intro', ['amount' => $amount, 'balance' => $balance]) }}</Raw>
      </p>
      <p class="m-0 mt-4 leading-6">
        <Raw>{{ __('mail.wallet_topped_up.usage') }}</Raw>
      </p>

      <EmailSpacer height="24px" />

      <EmailButton href="{{ $url }}">
        <Raw>{{ __('mail.wallet_topped_up.button') }}</Raw>
      </EmailButton>
    </EmailMessage>
  </EmailLayout>
</template>
