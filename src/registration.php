<?php

/**
 * @package FalconMedia_AgenticCheckoutMollie
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

use Magento\Framework\Component\ComponentRegistrar;

ComponentRegistrar::register(ComponentRegistrar::MODULE, 'FalconMedia_AgenticCheckoutMollie', __DIR__);
