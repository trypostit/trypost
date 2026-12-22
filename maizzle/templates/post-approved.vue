<template>
  <EmailLayout>
    <EmailMessage authenticated>
      <EmailHeading>
        <Raw>{{ __('mail.post_approved.heading') }}</Raw>
      </EmailHeading>

      <p class="m-0 leading-6">
        <Raw>{{ __('mail.post_approved.body', ['name' => $approverName, 'workspace' => $workspaceName]) }}</Raw>
      </p>

      <Raw>@if($channel)</Raw>
        <p class="m-0 mt-4 text-sm font-semibold text-foreground">
          <Raw>{{ __('mail.post_approved.channel') }}</Raw>
        </p>
        <ChannelCard />
      <Raw>@endif</Raw>
      <p class="m-0 mt-4 text-sm font-semibold text-foreground">
        <Raw>{{ __('mail.post_approved.goes_out') }}</Raw>
      </p>
      <p class="m-0 mt-2 leading-6 text-sm">
        <Raw>{{ $goesOutAt ?? __('mail.post_approved.publishing_now') }}</Raw>
      </p>

      <EmailSpacer height="24px" />

      <EmailButton href="{{ $url }}">
        <Raw>{{ __('mail.post_approved.button') }}</Raw>
      </EmailButton>
    </EmailMessage>
  </EmailLayout>
</template>
