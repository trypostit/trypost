<template>
  <EmailLayout>
    <EmailMessage authenticated>
      <EmailHeading>
        <Raw>{{ __('mail.post_published.heading') }}</Raw>
      </EmailHeading>

      <p class="m-0 leading-6">
        <Raw>{{ __('mail.post_published.body', ['workspace' => $workspaceName]) }}</Raw>
      </p>

      <PostPreview />

      <EmailSpacer height="24px" />

      <Raw>@if($publishedUrl)</Raw>
        <table role="presentation" align="center" class="mx-auto">
          <tr>
            <td class="align-middle">
              <EmailButton href="{{ $publishedUrl }}" variant="primary" size="sm">
                <Raw>{{ __('mail.post_published.button') }}</Raw>
              </EmailButton>
            </td>
            <td class="w-3 sm:w-2" aria-hidden="true">&nbsp;</td>
            <td class="align-middle">
              <EmailButton href="{{ $url }}" variant="secondary" size="sm">
                <Raw>{{ __('mail.post_published.open_in_app') }}</Raw>
              </EmailButton>
            </td>
          </tr>
        </table>
      <Raw>@else</Raw>
        <EmailButton href="{{ $url }}">
          <Raw>{{ __('mail.post_published.open_in_app') }}</Raw>
        </EmailButton>
      <Raw>@endif</Raw>
    </EmailMessage>
  </EmailLayout>
</template>
