<template>
  <EmailLayout>
    <EmailMessage authenticated>
      <EmailHeading>
        <Raw>{{ __('mail.post_note_mentioned.heading') }}</Raw>
      </EmailHeading>

      <p class="m-0 leading-6">
        <Raw>{{ __('mail.post_note_mentioned.body', ['author' => $authorName, 'workspace' => $workspaceName]) }}</Raw>
      </p>

      <div class="email-context">
        <p class="m-0 leading-6 text-foreground" style="white-space: pre-line;"><Raw>{{ $noteBody }}</Raw></p>
      </div>

      <div class="email-context">
        <p class="m-0 text-sm font-semibold text-foreground">
          <Raw>{{ __('mail.post_note_mentioned.post_title') }}</Raw>
        </p>
        <p class="m-0 mt-2 leading-6 text-sm" style="white-space: pre-line;"><Raw>{{ $postExcerpt !== '' ? $postExcerpt : __('mail.post_note_mentioned.post_without_text') }}</Raw></p>
        <Raw>@if($channel)</Raw>
          <ChannelCard />
        <Raw>@endif</Raw>
      </div>

      <EmailSpacer height="24px" />

      <EmailButton href="{{ $url }}">
        <Raw>{{ __('mail.post_note_mentioned.button') }}</Raw>
      </EmailButton>
    </EmailMessage>
  </EmailLayout>
</template>
