<template>
  <EmailLayout>
    <EmailMessage authenticated>
      <EmailHeading>
        <Raw>{{ __('mail.post_approval_requested.heading') }}</Raw>
      </EmailHeading>

      <p class="m-0 leading-6">
        <Raw>{{ __('mail.post_approval_requested.body', ['name' => $requesterName, 'email' => $requesterEmail, 'workspace' => $workspaceName]) }}</Raw>
      </p>

      <div class="email-context">
        <p class="m-0 leading-6 text-sm text-foreground" style="white-space: pre-line;"><Raw>{{ $postExcerpt !== '' ? $postExcerpt : __('mail.post_approval_requested.post_without_text') }}</Raw></p>
      </div>

      <Raw>@if($channel)</Raw>
        <p class="m-0 mt-4 text-sm font-semibold text-foreground">
          <Raw>{{ __('mail.post_approval_requested.channel') }}</Raw>
        </p>
        <ChannelCard />
      <Raw>@endif</Raw>

      <p class="m-0 mt-4 text-sm font-semibold text-foreground">
        <Raw>{{ __('mail.post_approval_requested.requested_time') }}</Raw>
      </p>
      <p class="m-0 mt-2 leading-6 text-sm">
        <Raw>@if($queued)</Raw>
          <Raw>{{ __('mail.post_approval_requested.next_queue_slot') }}</Raw>
        <Raw>@elseif($requestedTime !== null)</Raw>
          <Raw>{{ $requestedTime }}</Raw>
        <Raw>@else</Raw>
          <Raw>{{ __('mail.post_approval_requested.as_soon_as_approved') }}</Raw>
        <Raw>@endif</Raw>
      </p>

      <EmailSpacer height="24px" />

      <EmailButton href="{{ $url }}">
        <Raw>{{ __('mail.post_approval_requested.button') }}</Raw>
      </EmailButton>
    </EmailMessage>
  </EmailLayout>
</template>
