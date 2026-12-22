// Stripe's own card screen. The app never sees the card number.
import { initPaymentSheet, initStripe, presentPaymentSheet } from '@stripe/stripe-react-native';

/** true: paid. false: the customer closed the card screen. Throws with Stripe's reason otherwise. */
export async function pay({ key, secret, user, address }) {
  await initStripe({ publishableKey: key, urlScheme: 'spt' });
  const a = await initPaymentSheet({ merchantDisplayName: 'SPT Manchester', paymentIntentClientSecret: secret, returnURL: 'spt://stripe-redirect',
    allowsDelayedPaymentMethods: false,
    defaultBillingDetails: { name: user.name, email: user.email, phone: address.phone, address: { line1: address.addressLine1, line2: address.addressLine2, city: address.city, postalCode: address.postalCode, country: 'GB' } } });
  if (a.error) throw new Error(a.error.message);
  const b = await presentPaymentSheet();
  if (!b.error) return true;
  if (b.error.code === 'Canceled') return false;
  throw new Error(b.error.message);
}
