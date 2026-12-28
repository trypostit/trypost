<template>
  <EmailLayout>
    <EmailMessage authenticated>
      <EmailHeading>
        <Raw>{{ __('mail.post_rejected.heading') }}</Raw>
      </EmailHeading>

      <p class="m-0 leading-6">
        <Raw>{{ __('mail.post_rejected.body', ['name' => $approverName, 'workspace' => $workspaceName]) }}</Raw>
      </p>

      <Raw>@if($channel)</Raw>
        <p class="m-0 mt-4 text-sm font-semibold text-foreground">
          <Raw>{{ __('mail.post_rejected.channel') }}</Raw>
        </p>
        <ChannelCard />
      <Raw>@endif</Raw>

      <EmailSpacer height="24px" />

      <EmailButton href="{{ $url }}">
        <Raw>{{ __('mail.post_rejected.button') }}</Raw>
      </EmailButton>
    </EmailMessage>
  </EmailLayout>
</template>
