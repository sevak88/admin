<?php

namespace WebtopUs\Admin\Support;

use RuntimeException;

/**
 * A URL download was refused or failed. The message is safe to show to admins.
 */
final class RemoteFileException extends RuntimeException {}
