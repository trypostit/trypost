<?php

declare(strict_types=1);

namespace App\Mcp\Tools\Post;

use App\Actions\Media\ResolveWorkspaceMedia;
use App\Actions\Post\AppendPostMedia;
use App\Actions\Post\HostInlineMedia;
use App\Exceptions\Post\QueueBusyException;
use App\Http\Resources\Api\PostResource;
use App\Mcp\Concerns\AuthorizesMcpTool;
use App\Models\Post;
use App\Support\PostMediaRules;
use App\Support\Requests\Post\PostMediaRequestRules;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[IsReadOnly(false)]
#[IsDestructive(true)]
#[IsOpenWorld(false)]
#[Description('Attach a file uploaded with request-media-upload-tool to a post. The upload_token is the value request-media-upload-tool returned; the file is resolved by that token within the current workspace, then appended after the post media (to reorder or remove media, call update-post-tool with the media ids in the new order). The file type must be one the post channel accepts (allowed_media_types in list-content-types-tool). Posts that are publishing, published or failed cannot change, except a post that failed for its channel\'s daily posting limit, which stays failed until update-post-tool or publish-post-tool sends it again with a status; a scheduled post edited by a member who needs approval goes back to pending_approval. The media rules per content_type (size, video duration, aspect ratio, GIF and MOV caps; see list-content-types-tool) are checked when the post is scheduled or published, and here when the post is already scheduled. A poll (content_type x_poll, mastodon_poll or threads_poll) takes no media, so attaching to one is refused whatever its status. Media is added to the post itself; to give a thread reply its own media, pass the upload_token in meta.thread_replies with update-post-tool.')]
class AttachMediaFromUploadTool extends Tool
{
    use AuthorizesMcpTool;

    public function handle(Request $request): Response|ResponseFactory
    {
        $postId = data_get($request->validate(['post_id' => ['required', 'uuid']]), 'post_id');
        $workspaceId = $request->user()?->current_workspace_id;

        $post = $workspaceId
            ? Post::where('workspace_id', $workspaceId)->find($postId)
            : null;

        if (! $post) {
            return Response::error('Post not found.');
        }

        if ($denied = $this->denyUnlessCan($request, 'update', $post, 'Post not found.')) {
            return $denied;
        }

        $validated = $request->validate([
            ...PostMediaRequestRules::attachFromUpload(),
            'meta' => PostMediaRules::metaRules(),
        ]);

        $media = ResolveWorkspaceMedia::byUploadTokens($post->workspace, [(string) data_get($validated, 'upload_token')])->first();

        if (! $media) {
            return Response::error(__('posts.errors.media_expired'));
        }

        if ($violation = PostMediaRequestRules::typeViolation($post, $media->type)) {
            return Response::error($violation);
        }

        try {
            AppendPostMedia::execute($post, [HostInlineMedia::item($media, $validated)], $request->user());
        } catch (QueueBusyException) {
            return Response::error(__('posts.errors.queue_busy'));
        }

        $post->refresh()->load(['socialAccount', 'labels']);

        return Response::structured([
            'post' => (new PostResource($post))->resolve(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'post_id' => $schema->string()->required()->description('UUID of the post to attach the uploaded media to.'),
            'upload_token' => $schema->string()->required()->description('upload_token returned by request-media-upload-tool, after the file was sent to its upload_url.'),
            'alt' => $schema->string()->description('Optional accessibility alt text for an image or a video (ignored for PDF; sent for a video only where supports_video_alt_text).'),
            'meta' => $schema->object()->description('Optional per-item settings: user_tags (Instagram feed images only: up to 20 of {username, x, y}, x and y between 0 and 1 from the top-left corner), cover_offset_ms (video cover frame in milliseconds, for content types with supports_video_cover).'),
        ];
    }
}
