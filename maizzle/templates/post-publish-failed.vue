<template>
  <EmailLayout>
    <EmailMessage authenticated>
      <EmailHeading>
        <Raw>{{ __('mail.post_publish_failed.heading') }}</Raw>
      </EmailHeading>

      <p class="m-0 leading-6">
        <Raw>{{ __('mail.post_publish_failed.body', ['workspace' => $workspaceName]) }}</Raw>
      </p>

      <PostPreview />
      <Raw>@if($publication['error'])</Raw>
        <EmailAlert title-key="mail.post_preview.error">
          <Raw>{{ $publication['error'] }}</Raw>
        </EmailAlert>
      <Raw>@endif</Raw>

      <EmailSpacer height="24px" />

      <EmailButton href="{{ $url }}">
        <Raw>{{ __('mail.post_publish_failed.button') }}</Raw>
      </EmailButton>
    </EmailMessage>
  </EmailLayout>
</template>
