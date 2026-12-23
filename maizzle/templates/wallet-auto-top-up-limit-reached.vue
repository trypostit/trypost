<template>
  <EmailLayout>
    <EmailMessage authenticated>
      <EmailHeading>
        <Raw>{{ __('mail.wallet_auto_top_up_limit_reached.heading') }}</Raw>
      </EmailHeading>

      <p class="m-0 leading-6">
        <Raw>{{ __('mail.wallet_auto_top_up_limit_reached.intro', ['total' => $monthTotal, 'limit' => $monthlyLimit, 'amount' => $amount]) }}</Raw>
      </p>
      <p class="m-0 mt-4 leading-6">
        <Raw>{{ __('mail.wallet_auto_top_up_limit_reached.balance', ['balance' => $balance]) }}</Raw>
      </p>
      <p class="m-0 mt-4 leading-6">
        <Raw>{{ __('mail.wallet_auto_top_up_limit_reached.cta') }}</Raw>
      </p>

      <EmailSpacer height="24px" />

      <EmailButton href="{{ $url }}">
        <Raw>{{ __('mail.wallet_auto_top_up_limit_reached.button') }}</Raw>
      </EmailButton>
    </EmailMessage>
  </EmailLayout>
</template>
