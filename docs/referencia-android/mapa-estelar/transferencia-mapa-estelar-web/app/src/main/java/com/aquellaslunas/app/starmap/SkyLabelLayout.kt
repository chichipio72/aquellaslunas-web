package com.aquellaslunas.app.starmap

/** Stable screen-space collision policy only; never moves a celestial anchor. */
data class SkyLabelBox(val left:Float,val top:Float,val right:Float,val bottom:Float) {
    fun intersects(b:SkyLabelBox)=left<b.right && right>b.left && top<b.bottom && bottom>b.top
    fun inside(width:Float,height:Float)=left>=0 && top>=0 && right<=width && bottom<=height
}
class SkyLabelLayout(private val width:Float,private val height:Float,private val exclusions:List<SkyLabelBox> = emptyList()) {
    private val placed=mutableListOf<SkyLabelBox>()
    fun accept(box:SkyLabelBox):Boolean {
        if(!box.inside(width,height) || exclusions.any {it.intersects(box)} || placed.any {it.intersects(box)})return false
        placed+=box;return true
    }
}
