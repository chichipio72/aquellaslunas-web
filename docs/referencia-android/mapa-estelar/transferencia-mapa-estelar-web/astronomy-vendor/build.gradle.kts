import java.security.MessageDigest

plugins { id("org.jetbrains.kotlin.jvm") }
kotlin { jvmToolchain(17) }

tasks.processResources {
    from("LICENSE") {
        into("META-INF")
        rename { "LICENSE.astronomy-engine" }
    }
}

val verifySource by tasks.registering {
    val source = layout.projectDirectory.file("src/main/kotlin/io/github/cosinekitty/astronomy/astronomy.kt")
    inputs.file(source)
    doLast {
        val digest = MessageDigest.getInstance("SHA-256")
            .digest(source.asFile.readBytes()).joinToString("") { "%02x".format(it) }
        check(digest == "b698f7564fdbd6db78fa5777778c2538b377c1506470dfaa5669c57399c81c9a") {
            "Astronomy Engine source differs from the pinned upstream release: $digest"
        }
    }
}
tasks.named("compileKotlin") { dependsOn(verifySource) }
