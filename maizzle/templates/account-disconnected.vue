<template>
  <EmailLayout>
    <EmailMessage authenticated>
      <EmailHeading>
        <Raw>{{ __('mail.account_disconnected.heading') }}</Raw>
      </EmailHeading>

      <p class="m-0 leading-6">
        <Raw>{!! __('mail.account_disconnected.intro', ['workspace' => '<strong>'.e($workspaceName).'</strong>']) !!}</Raw>
      </p>

      <table role="presentation" class="w-full mt-6">
        <tr>
          <td class="rounded-xl border border-solid border-border p-5 sm:p-4">
            <ChannelIdentity platform="$account->platform" account-name="$account->accountDisplayName()" />
          </td>
        </tr>
      </table>

      <p class="m-0 mt-4 leading-6">
        <Raw>{{ __('mail.account_disconnected.reasons_title') }}</Raw>
      </p>

      <EmailList>
        <li><Raw>{{ __('mail.account_disconnected.reason_expired') }}</Raw></li>
        <li><Raw>{{ __('mail.account_disconnected.reason_revoked') }}</Raw></li>
        <li><Raw>{{ __('mail.account_disconnected.reason_error') }}</Raw></li>
      </EmailList>

      <p class="m-0 mt-4 leading-6">
        <Raw>{{ __('mail.account_disconnected.reconnect_cta') }}</Raw>
      </p>

      <EmailSpacer height="24px" />

      <EmailButton href="{{ $url }}">
        <Raw>{{ __('mail.account_disconnected.button') }}</Raw>
      </EmailButton>
    </EmailMessage>
  </EmailLayout>
</template>
