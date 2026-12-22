<?php
// Class Thumbimage
class ThumbImage
{
	// Picture source for thumbnail.
    private $source;

	/**
	 * Constructor to initialize the source image path.
	 *
	 * @param string $sourceImagePath Path to the source image.
	 */
    public function __construct($sourceImagePath)
    {
        $this->source = $sourceImagePath;
    }

	/**
	 * Method to get the picture source for thumbnail.
	 *
	 * @return string The source image path.
	 */
	public function getSource(){
		return $this->source;
	}

	/**
	 * Method to create the picture thumbnail.
	 *
	 * @param string $destImagePath Path to save the thumbnail image.
	 * @param int $thumbWidth Width of the thumbnail image. Default is 100.
	 */
    public function createThumb($destImagePath, $thumbWidth=100)
    {
        $temporaryImagePath = $destImagePath . '.tmp-' . bin2hex(random_bytes(8))
            . '.' . pathinfo($destImagePath, PATHINFO_EXTENSION);
        $thumb = null;

        try {
            $thumb = new Imagick($this->source);
            if (!$thumb->resizeImage($thumbWidth, 0, Imagick::FILTER_LANCZOS, 1)) {
                throw new RuntimeException('Unable to resize thumbnail image.');
            }
            if (!$thumb->writeImage($temporaryImagePath)) {
                throw new RuntimeException('Unable to write thumbnail image.');
            }

            clearstatcache(true, $temporaryImagePath);
            $thumbnailSize = is_file($temporaryImagePath) ? filesize($temporaryImagePath) : false;
            if ($thumbnailSize === false || $thumbnailSize === 0) {
                throw new RuntimeException('Thumbnail image was written as an empty file.');
            }
            if (!rename($temporaryImagePath, $destImagePath)) {
                throw new RuntimeException('Unable to move thumbnail image into place.');
            }
        } catch (Throwable $exception) {
            if (is_file($temporaryImagePath) && !@unlink($temporaryImagePath)) {
                error_log("Unable to remove incomplete thumbnail: {$temporaryImagePath}");
            }
            throw $exception;
        } finally {
            if ($thumb instanceof Imagick) {
                $thumb->clear();
            }
        }
    }
}