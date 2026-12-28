<template>
  <EmailLayout>
    <EmailMessage authenticated>
      <EmailHeading>
        <Raw>{{ __('mail.wallet_auto_topped_up.heading') }}</Raw>
      </EmailHeading>

      <p class="m-0 leading-6">
        <Raw>{{ __('mail.wallet_auto_topped_up.intro', ['amount' => $amount, 'card' => $card, 'balance' => $balance]) }}</Raw>
      </p>
      <p class="m-0 mt-4 leading-6">
        <Raw>@if($monthlyLimit !== null)</Raw>
        <Raw>{{ __('mail.wallet_auto_topped_up.month_total_with_limit', ['total' => $monthTotal, 'limit' => $monthlyLimit]) }}</Raw>
        <Raw>@else</Raw>
        <Raw>{{ __('mail.wallet_auto_topped_up.month_total', ['total' => $monthTotal]) }}</Raw>
        <Raw>@endif</Raw>
      </p>
      <p class="m-0 mt-4 leading-6">
        <Raw>{{ __('mail.wallet_auto_topped_up.manage') }}</Raw>
      </p>

      <EmailSpacer height="24px" />

      <EmailButton href="{{ $url }}">
        <Raw>{{ __('mail.wallet_auto_topped_up.button') }}</Raw>
      </EmailButton>
    </EmailMessage>
  </EmailLayout>
</template>
