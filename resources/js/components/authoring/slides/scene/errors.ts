/**
 * The refusals of the scene converter (owner decision O-16). The Studio words each one through
 * `authoring.scene.errors.<kind>`; `slide` is the 1-based number of the slide it happened on, or null.
 */
export type SceneConvertErrorKind =
    | 'SceneNotPptx'
    | 'SceneLegacy'
    | 'SceneTooLarge'
    | 'SceneMacro'
    | 'SceneUnreadable'
    | 'SceneNoSlides'
    /** More slides than a scene holds (40). */
    | 'SceneTooMany'
    /** More distinct pictures than a scene holds (150): too many animated or revealed shapes. */
    | 'SceneTooManyPictures'
    /** A slide could not be drawn (or took too long); `slide` is its 1-based number. */
    | 'SceneSlideFailed'
    | 'SceneCancelled'
    /**
     * The code that opens PowerPoint files could not be loaded (a lost connection, or a Studio page left open
     * through an update): the file is fine, trying again or reloading the page helps.
     */
    | 'SceneToolsUnavailable'
    /** The chosen file could not be read from the author's device (moved, deleted, still syncing from a cloud folder). */
    | 'SceneFileNotRead';

export class SceneConvertError extends Error {
    constructor(
        public readonly kind: SceneConvertErrorKind,
        public readonly slide: number | null = null,
    ) {
        super(slide === null ? kind : `${kind} (slide ${slide})`);
        // Like PptxDeckError: the importer branches on `name`.
        this.name = kind;
    }
}
