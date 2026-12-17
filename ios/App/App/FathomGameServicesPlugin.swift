import Foundation
import UIKit
import Capacitor
import GameKit

/// Game Center (achievements + leaderboards) and iCloud key-value cloud save for Fathom.
/// JS side: native/fathom-native.js (window.Capacitor.Plugins.FathomGameServices).
/// Everything here is optional: the game plays fully offline with no account.
@objc(FathomGameServicesPlugin)
public class FathomGameServicesPlugin: CAPPlugin, CAPBridgedPlugin, GKGameCenterControllerDelegate {
    public let identifier = "FathomGameServicesPlugin"
    public let jsName = "FathomGameServices"
    public let pluginMethods: [CAPPluginMethod] = [
        CAPPluginMethod(name: "signIn", returnType: CAPPluginReturnPromise),
        CAPPluginMethod(name: "unlockAchievement", returnType: CAPPluginReturnPromise),
        CAPPluginMethod(name: "submitScore", returnType: CAPPluginReturnPromise),
        CAPPluginMethod(name: "showLeaderboards", returnType: CAPPluginReturnPromise),
        CAPPluginMethod(name: "showAchievements", returnType: CAPPluginReturnPromise),
        CAPPluginMethod(name: "cloudSave", returnType: CAPPluginReturnPromise),
        CAPPluginMethod(name: "cloudLoad", returnType: CAPPluginReturnPromise)
    ]

    private let kv = NSUbiquitousKeyValueStore.default
    private let saveKey = "fathom-save-v1"
    private let maxBytes = 1_000_000          // iCloud KV store: 1 MB per app
    private var handlerInstalled = false
    private var pendingSignIns: [CAPPluginCall] = []

    override public func load() {
        NotificationCenter.default.addObserver(
            self, selector: #selector(cloudChangedExternally(_:)),
            name: NSUbiquitousKeyValueStore.didChangeExternallyNotification, object: kv)
        kv.synchronize()
    }

    @objc private func cloudChangedExternally(_ note: Notification) {
        notifyListeners("cloudChanged", data: [:])
    }

    private var player: GKLocalPlayer { GKLocalPlayer.local }

    // MARK: sign in

    @objc func signIn(_ call: CAPPluginCall) {
        if player.isAuthenticated {
            call.resolve(["signedIn": true, "playerName": player.displayName])
            return
        }
        if handlerInstalled {
            // Game Center only shows its sign-in sheet once per launch. After a cancel the
            // player has to sign in from the Settings app (Settings > Game Center).
            call.resolve(["signedIn": false, "reason": "Sign in to Game Center in the Settings app to save achievements and scores."])
            return
        }
        handlerInstalled = true
        pendingSignIns.append(call)
        DispatchQueue.main.async {
            self.player.authenticateHandler = { [weak self] viewController, error in
                guard let self = self else { return }
                if let vc = viewController {
                    self.bridge?.viewController?.present(vc, animated: true)
                    return
                }
                let ok = self.player.isAuthenticated
                let calls = self.pendingSignIns
                self.pendingSignIns.removeAll()
                for c in calls {
                    var result: [String: Any] = ["signedIn": ok]
                    if ok { result["playerName"] = self.player.displayName }
                    if let e = error { result["reason"] = e.localizedDescription }
                    c.resolve(result)
                }
                self.notifyListeners("signInChanged", data: ["signedIn": ok])
            }
        }
    }

    // MARK: achievements & leaderboards

    @objc func unlockAchievement(_ call: CAPPluginCall) {
        guard let id = call.getString("id"), !id.isEmpty else { call.reject("Missing id"); return }
        guard player.isAuthenticated else { call.reject("Not signed in to Game Center"); return }
        let a = GKAchievement(identifier: id)
        a.percentComplete = 100
        a.showsCompletionBanner = true
        GKAchievement.report([a]) { error in
            if let e = error { call.reject(e.localizedDescription) } else { call.resolve() }
        }
    }

    @objc func submitScore(_ call: CAPPluginCall) {
        guard let id = call.getString("leaderboardId"), !id.isEmpty else { call.reject("Missing leaderboardId"); return }
        guard player.isAuthenticated else { call.reject("Not signed in to Game Center"); return }
        let score = call.getInt("score") ?? 0
        GKLeaderboard.submitScore(score, context: 0, player: player, leaderboardIDs: [id]) { error in
            if let e = error { call.reject(e.localizedDescription) } else { call.resolve() }
        }
    }

    // Game Center UI. Capacitor calls plugin methods on a background queue, and
    // building GKGameCenterViewController there crashed the app (achievements and
    // leaderboards buttons). The UI now opens on the main thread through the system
    // Game Center overlay (GKAccessPoint, iOS 14+).
    @objc func showLeaderboards(_ call: CAPPluginCall) {
        let id = call.getString("leaderboardId") ?? ""
        DispatchQueue.main.async {
            guard self.player.isAuthenticated else { call.reject("Not signed in to Game Center"); return }
            if id.isEmpty {
                GKAccessPoint.shared.trigger(state: .leaderboards) {}
            } else if #available(iOS 18.0, *) {
                GKAccessPoint.shared.trigger(leaderboardID: id, playerScope: .global, timeScope: .allTime) {}
            } else {
                // iOS 16 and 17 cannot open one leaderboard from the access point.
                let vc = GKGameCenterViewController(leaderboardID: id, playerScope: .global, timeScope: .allTime)
                vc.gameCenterDelegate = self
                self.bridge?.viewController?.present(vc, animated: true)
            }
            call.resolve()
        }
    }

    @objc func showAchievements(_ call: CAPPluginCall) {
        DispatchQueue.main.async {
            guard self.player.isAuthenticated else { call.reject("Not signed in to Game Center"); return }
            GKAccessPoint.shared.trigger(state: .achievements) {}
            call.resolve()
        }
    }

    public func gameCenterViewControllerDidFinish(_ gameCenterViewController: GKGameCenterViewController) {
        gameCenterViewController.dismiss(animated: true)
    }

    // MARK: cloud save (iCloud key-value store; works without Game Center)

    @objc func cloudSave(_ call: CAPPluginCall) {
        guard let data = call.getString("data") else { call.reject("Missing data"); return }
        if data.utf8.count > maxBytes { call.reject("Save is too large for iCloud"); return }
        kv.set(data, forKey: saveKey)
        kv.synchronize()
        call.resolve()
    }

    @objc func cloudLoad(_ call: CAPPluginCall) {
        kv.synchronize()
        if let s = kv.string(forKey: saveKey) {
            call.resolve(["data": s])
        } else {
            call.resolve(["data": NSNull()])
        }
    }
}
