/** What is wrong with a definition, as the PHP side would say it when the content is published: the editor learns it as they build. */
export interface Problem {
    /** The translation key of what is wrong */
    key: string;
    params: Record<string, string | number>;
    /** The question it is about, or `questions`, `confirmation`, `notifications` */
    target: string;
}
