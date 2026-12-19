<?php

namespace WebtopUs\Admin\Maps;

use RuntimeException;

/**
 * A geocoder could not be asked, or refused. The message is logged, never shown, and must not hold a key.
 */
class GeocodingFailed extends RuntimeException {}
