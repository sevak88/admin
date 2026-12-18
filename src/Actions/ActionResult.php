<?php

namespace WebtopUs\Admin\Actions;

use Symfony\Component\HttpFoundation\Response;

/**
 * What the admin shows after an action runs: a message, an error, a new page, or a file to save.
 */
final readonly class ActionResult
{
    private function __construct(
        public string $type,
        public ?string $message = null,
        public ?string $url = null,
        public ?Response $response = null,
    ) {}

    /**
     * Show a message, then reload the list or record, which the action may have changed.
     */
    public static function message(string $message): self
    {
        return new self('message', message: $message);
    }

    /**
     * Show an error. Nothing is reloaded.
     */
    public static function error(string $message): self
    {
        return new self('error', message: $message);
    }

    /**
     * Go to a URL in the same tab.
     */
    public static function redirect(string $url): self
    {
        return new self('redirect', url: Action::checkedUrl($url));
    }

    /**
     * Open a URL in a new tab.
     */
    public static function openUrl(string $url): self
    {
        return new self('open', url: Action::checkedUrl($url));
    }

    /**
     * Send a file, such as from response()->download() or Excel::download(). The browser saves it.
     */
    public static function download(Response $response): self
    {
        return new self('download', response: $response);
    }

    public function isDownload(): bool
    {
        return $this->response !== null;
    }

    /**
     * @return array{type: string, message: string|null, url: string|null}
     */
    public function toArray(): array
    {
        return ['type' => $this->type, 'message' => $this->message, 'url' => $this->url];
    }
}
