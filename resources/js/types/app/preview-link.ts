/** A clickable stretch of a post's text, as written; a mention is a `tag`. */
export interface PreviewLink {
    kind: 'link' | 'tag';
    start: number;
    value: string;
}
