<template>
  <EmailLayout>
    <EmailMessage authenticated>
      <EmailHeading>
        <Raw>{{ __('mail.wallet_posts_at_risk.heading') }}</Raw>
      </EmailHeading>

      <p class="m-0 leading-6">
        <Raw>{{ __('mail.wallet_posts_at_risk.intro', ['balance' => $balance, 'cost' => $cost]) }}</Raw>
      </p>

      <Raw>@foreach($groups as $group)</Raw>
      <table role="presentation" class="w-full mt-4">
        <tr>
          <td class="rounded-xl border border-solid border-border p-5 sm:p-4">
            <ChannelIdentity platform="$group['account']->platform" account-name="$group['account']->accountDisplayName()" />
            <p class="m-0 mt-3 text-sm text-muted-foreground">
              <Raw>{{ trans_choice('mail.wallet_posts_at_risk.posts_label', $group['postCount'], ['count' => $group['postCount'], 'times' => $group['times'], 'timezone' => $timezone]) }}</Raw>
            </p>
          </td>
        </tr>
      </table>
      <Raw>@endforeach</Raw>

      <p class="m-0 mt-4 leading-6">
        <Raw>{{ __('mail.wallet_posts_at_risk.cta') }}</Raw>
      </p>

      <EmailSpacer height="24px" />

      <EmailButton href="{{ $url }}">
        <Raw>{{ __('mail.wallet_posts_at_risk.button') }}</Raw>
      </EmailButton>
    </EmailMessage>
  </EmailLayout>
</template>
