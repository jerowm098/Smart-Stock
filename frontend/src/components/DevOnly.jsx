import { useDevMode } from '../lib/devMode.js';

/** Renders its children only while Dev Mode is ON (Settings -> Dev Mode). */
export default function DevOnly({ children }) {
    const devMode = useDevMode();
    return devMode ? children : null;
}
