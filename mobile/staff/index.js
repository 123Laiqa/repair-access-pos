import { registerRootComponent } from 'expo';

// EXPO_PUBLIC_FULL_APP=1 builds the full POS app (src/full): every page, a made-up shop, no server. Without it this is
// the staff app that is in use today, and none of src/full goes into the build.
const App = process.env.EXPO_PUBLIC_FULL_APP === '1' ? require('./src/full/FullApp').default : require('./App').default;

// registerRootComponent calls AppRegistry.registerComponent('main', () => App);
// It also ensures that whether you load the app in Expo Go or in a native build,
// the environment is set up appropriately
registerRootComponent(App);
