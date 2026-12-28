<script setup lang="ts">
defineProps<{ authenticated?: boolean }>();

const socialLinks = [
  { name: 'GitHub', url: 'https://github.com/trypostit/trypost', image: 'github' },
  { name: 'X', url: 'https://x.com/trypostit', image: 'x' },
  { name: 'YouTube', url: 'https://www.youtube.com/@trypostit', image: 'youtube' },
  { name: 'Discord', url: 'https://trypost.it/discord', image: 'discord' },
  { name: 'Instagram', url: 'https://www.instagram.com/trypost.it', image: 'instagram' },
];

const imageSource = (image: string): string => `{{ asset('/images/emails/social/${image}.png') }}`;
</script>

<template>
  <tr>
    <td align="center" class="text-center text-muted-foreground text-xs leading-5 px-6 py-6">
      <p class="m-0 mb-2">
        <Raw>{!! str_replace(':brand', '<a href="https://trypost.it" target="_blank" style="color: inherit; font-weight: 600; text-decoration: none;">TryPost</a>', e(__('mail.layout.tagline'))) !!}</Raw>
      </p>

      <p v-if="authenticated" class="m-0 mt-2">
        <a href="{{ route('app.notifications.preferences') }}" target="_blank" class="text-muted-foreground underline">
          <Raw>{{ __('mail.layout.manage_notifications') }}</Raw>
        </a>
      </p>

      <table role="presentation" cellpadding="0" cellspacing="0" border="0" class="mx-auto mt-3">
        <tr>
          <td v-for="link in socialLinks" :key="link.image" class="px-1">
            <a :href="link.url" target="_blank">
              <img :src="imageSource(link.image)" width="20" height="20" :alt="link.name">
            </a>
          </td>
        </tr>
      </table>

      <p class="m-0 mt-3">
        &copy; <Raw>{{ date('Y') }}</Raw> TryPost.it
      </p>
    </td>
  </tr>
</template>
