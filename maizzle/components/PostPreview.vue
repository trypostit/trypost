<template>
  <table role="presentation" class="w-full mt-6">
    <tr>
      <td class="rounded-xl border border-solid border-border p-5 sm:p-4">
        <ChannelIdentity platform="$publication['platform']" account-name="$publication['accountName']" />

        <Raw>@if($postPreview['text'] !== '')</Raw>
          <p class="m-0 mt-5 leading-6 text-foreground" style="white-space: pre-line;"><Raw>{{ $postPreview['text'] }}</Raw></p>
        <Raw>@endif</Raw>

        <Raw>@if($postPreview['image'])</Raw>
          <img
            src="{{ $postPreview['image']['url'] }}"
            alt="{{ $postPreview['image']['alt'] }}"
            width="{{ $postPreview['image']['width'] }}"
            class="mt-5 h-auto max-w-full rounded-lg"
          >
        <Raw>@elseif($postPreview['text'] === '')</Raw>
          <p class="m-0 mt-5 text-sm text-muted-foreground"><Raw>{{ $postPreview['attachment'] ?: __('mail.post_preview.no_text') }}</Raw></p>
        <Raw>@endif</Raw>
      </td>
    </tr>
  </table>
</template>
