<template>
  <EmailLayout>
    <EmailMessage authenticated>
      <EmailHeading>
        <Raw>{{ __('mail.wallet_posts_blocked.heading') }}</Raw>
      </EmailHeading>

      <p class="m-0 leading-6">
        <Raw>{{ trans_choice('mail.wallet_posts_blocked.intro', $count, ['balance' => $balance, 'cost' => $cost]) }}</Raw>
      </p>

      <Raw>@foreach($groups as $group)</Raw>
      <table role="presentation" class="w-full mt-4">
        <tr>
          <td class="rounded-xl border border-solid border-border p-5 sm:p-4">
            <ChannelIdentity platform="$group['account']->platform" account-name="$group['account']->accountDisplayName()" />
            <Raw>@foreach($group['posts'] as $post)</Raw>
            <p class="m-0 mt-3 text-sm text-muted-foreground">
              <a href="{{ $post['url'] }}" style="color: inherit; text-decoration: underline;"><Raw>{{ $post['excerpt'] }}</Raw></a>
            </p>
            <Raw>@endforeach</Raw>
          </td>
        </tr>
      </table>
      <Raw>@endforeach</Raw>

      <p class="m-0 mt-4 leading-6">
        <Raw>{{ __('mail.wallet_posts_blocked.cta') }}</Raw>
      </p>

      <EmailSpacer height="24px" />

      <EmailButton href="{{ $url }}">
        <Raw>{{ __('mail.wallet_posts_blocked.button') }}</Raw>
      </EmailButton>
    </EmailMessage>
  </EmailLayout>
</template>
