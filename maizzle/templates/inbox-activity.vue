<template>
  <EmailLayout>
    <EmailMessage authenticated>
      <EmailHeading>
        <Raw>@if($isReview)</Raw>
          <Raw>@if($stars !== '')</Raw>
            <Raw>{{ __('mail.inbox_activity.review_heading_rated', ['stars' => $stars]) }}</Raw>
          <Raw>@else</Raw>
            <Raw>{{ __('mail.inbox_activity.review_heading') }}</Raw>
          <Raw>@endif</Raw>
        <Raw>@else</Raw>
          <Raw>{{ trans_choice('mail.inbox_activity.heading', $peopleCount, ['count' => $peopleCount]) }}</Raw>
        <Raw>@endif</Raw>
      </EmailHeading>

      <p class="m-0 leading-6">
        <Raw>{{ $isReview ? __('mail.inbox_activity.review_subtitle') : __('mail.inbox_activity.subtitle') }}</Raw>
      </p>

      <table role="presentation" class="w-full mt-6">
        <tr>
          <td class="rounded-xl border border-solid border-border p-5 sm:p-4">
            <ChannelIdentity platform="$channel['platform']" account-name="$channel['name']" />

            <Raw>@if($isReview && filled($reviewerName))</Raw>
              <p class="m-0 mt-5 text-sm leading-5 font-semibold text-foreground"><Raw>{{ $reviewerName }}</Raw></p>
            <Raw>@endif</Raw>

            <Raw>@if($excerpt !== '')</Raw>
              <p class="m-0 mt-3 leading-6 text-foreground" style="white-space: pre-line;"><Raw>{{ $excerpt }}</Raw></p>
            <Raw>@else</Raw>
              <p class="m-0 mt-3 text-sm text-muted-foreground"><Raw>{{ $isReview ? __('mail.inbox_activity.review_without_text') : __('mail.inbox_activity.post_without_text') }}</Raw></p>
            <Raw>@endif</Raw>

            <Raw>@if($time)</Raw>
              <p class="m-0 mt-4 text-[13px] leading-[18px] text-muted-foreground"><Raw>{{ __($isReview ? 'mail.inbox_activity.reviewed_at' : 'mail.inbox_activity.published_at', ['time' => $time, 'timezone' => $timezone]) }}</Raw></p>
            <Raw>@endif</Raw>
          </td>
        </tr>
      </table>

      <EmailSpacer height="24px" />

      <EmailButton href="{{ $url }}">
        <Raw>{{ $isReview ? __('mail.inbox_activity.review_button') : __('mail.inbox_activity.button') }}</Raw>
      </EmailButton>
    </EmailMessage>
  </EmailLayout>
</template>
