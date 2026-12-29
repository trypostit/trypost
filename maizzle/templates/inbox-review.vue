<template>
  <EmailLayout>
    <EmailMessage authenticated>
      <EmailHeading>
        <Raw>@if(filled($stars))</Raw>
          <Raw>{{ __('mail.inbox_review.heading_rated', ['stars' => $stars]) }}</Raw>
        <Raw>@else</Raw>
          <Raw>{{ __('mail.inbox_review.heading') }}</Raw>
        <Raw>@endif</Raw>
      </EmailHeading>

      <p class="m-0 leading-6">
        <Raw>{{ __('mail.inbox_review.subtitle') }}</Raw>
      </p>

      <table role="presentation" class="w-full mt-6">
        <tr>
          <td class="rounded-xl border border-solid border-border p-5 sm:p-4">
            <ChannelIdentity platform="$channel['platform']" account-name="$channel['name']" />

            <Raw>@if(filled($reviewerName))</Raw>
              <p class="m-0 mt-5 text-sm leading-5 font-semibold text-foreground"><Raw>{{ $reviewerName }}</Raw></p>
            <Raw>@endif</Raw>

            <Raw>@if(filled($reviewText))</Raw>
              <p class="m-0 mt-3 leading-6 text-foreground" style="white-space: pre-line;"><Raw>{{ $reviewText }}</Raw></p>
            <Raw>@else</Raw>
              <p class="m-0 mt-3 text-sm text-muted-foreground"><Raw>{{ __('mail.inbox_review.without_text') }}</Raw></p>
            <Raw>@endif</Raw>

            <Raw>@if(filled($reviewedAt))</Raw>
              <p class="m-0 mt-4 text-sm text-muted-foreground"><Raw>{{ __('mail.inbox_review.reviewed_at', ['time' => $reviewedAt, 'timezone' => $timezone]) }}</Raw></p>
            <Raw>@endif</Raw>
          </td>
        </tr>
      </table>

      <EmailSpacer height="24px" />

      <EmailButton href="{{ $url }}">
        <Raw>{{ __('mail.inbox_review.button') }}</Raw>
      </EmailButton>
    </EmailMessage>
  </EmailLayout>
</template>
