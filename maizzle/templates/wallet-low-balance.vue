<template>
  <EmailLayout>
    <EmailMessage authenticated>
      <EmailHeading>
        <Raw>{{ __('mail.wallet_low_balance.heading') }}</Raw>
      </EmailHeading>

      <p class="m-0 leading-6">
        <Raw>{{ __('mail.wallet_low_balance.intro', ['balance' => $balance]) }}</Raw>
      </p>
      <p class="m-0 mt-4 leading-6">
        <Raw>{{ __('mail.wallet_low_balance.cta') }}</Raw>
      </p>

      <EmailSpacer height="24px" />

      <EmailButton href="{{ $url }}">
        <Raw>{{ __('mail.wallet_low_balance.button') }}</Raw>
      </EmailButton>
    </EmailMessage>
  </EmailLayout>
</template>
