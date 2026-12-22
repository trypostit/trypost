<template>
  <EmailLayout>
    <EmailMessage authenticated>
      <EmailHeading>
        <Raw>{{ __('mail.wallet_auto_top_up_failed.heading') }}</Raw>
      </EmailHeading>

      <p class="m-0 leading-6">
        <Raw>{{ __('mail.wallet_auto_top_up_failed.intro') }}</Raw>
      </p>
      <p class="m-0 mt-4 leading-6">
        <Raw>{{ __('mail.wallet_auto_top_up_failed.balance', ['balance' => $balance]) }}</Raw>
      </p>
      <p class="m-0 mt-4 leading-6">
        <Raw>{{ __('mail.wallet_auto_top_up_failed.cta') }}</Raw>
      </p>

      <EmailSpacer height="24px" />

      <EmailButton href="{{ $url }}">
        <Raw>{{ __('mail.wallet_auto_top_up_failed.button') }}</Raw>
      </EmailButton>
    </EmailMessage>
  </EmailLayout>
</template>
