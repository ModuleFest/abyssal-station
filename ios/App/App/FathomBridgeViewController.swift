import UIKit
import Capacitor

/// Registers the app's own native plugin (Game Center + iCloud save) with Capacitor.
class FathomBridgeViewController: CAPBridgeViewController {
    override open func capacitorDidLoad() {
        bridge?.registerPluginInstance(FathomGameServicesPlugin())
    }
}
