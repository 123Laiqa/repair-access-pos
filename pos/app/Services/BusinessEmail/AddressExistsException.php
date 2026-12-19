<?php

namespace App\Services\BusinessEmail;

/** The address is already a mailbox on the hosting: the owner can reset its password to connect it to the POS. */
final class AddressExistsException extends ProvisioningException
{
}
